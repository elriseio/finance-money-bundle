# itests/ — integration load-testing pipeline

## What this is

`itests/` is the integration load-testing subsystem of the
`finance-money-bundle`. It runs the project's real monetary hot
paths (decimal arithmetic, currency conversion, fund-converter
round-trips, exchange-rate cache) under controlled concurrency on
the PHP runtime, with a fixed JSON metrics contract and a CI
smoke gate. It exists because `bench/` only covers single-process
micro-benchmarks on synthetic shapes (see ADR-0011).

The four canonical scenarios are `decimal_arithmetic`,
`currency_conversion`, `fund_converter`, and `exchange_rate_cache`;
each is independent and can be composed into a multi-process run.

## How it differs from `bench/`

| Dimension   | `bench/`                                        | `itests/`                                                |
|-------------|-------------------------------------------------|----------------------------------------------------------|
| Process     | single PHP process                              | bounded worker pool (`proc_open`, opt-in concurrency)    |
| Tooling     | `phpbench/phpbench` (`Revs`/`Iterations` loop)  | CLI scenarios invoked as `php itests/scenarios/<name>.php` |
| Shape       | synthetic — each subject builds its own shape   | realistic seed dataset (operands, currencies, exchange rates, multipliers) |
| Counters    | wall-clock + memory delta                       | wall-clock + p50/p95/p99 latency + peak RSS + opcache/JIT status |
| CI          | opt-in (`composer bench` is not gated)          | smoke gate on push to `develop` and PRs into `master`    |
| Worker models | single PHP process                          | `fpm`, `cli-loop`, `roadrunner` matrix (DE-013) — three runtime shapes the load-testing envelope runs against |

## Worker-Model Matrix

The parallel runner (DE-013) drives the same scenarios against
three runtime shapes. The matrix exists because the bundle has
no DB-vendor matrix to swap on (the dbal-manager AR-049
analogue); the worker-model dimension replaces the vendor
dimension and gives the trend dashboard a way to distinguish
production-shape runs from conservative-baseline runs.

| Model       | Command prefix                                       | When to use                                  | Fallback |
|-------------|------------------------------------------------------|----------------------------------------------|----------|
| `fpm`       | `php -S 127.0.0.1:<port> itests/fixtures/fpm_router.php` | HTTP-fronted apps, FPM is the deployment target | `cli-loop` |
| `cli-loop`  | `php -d memory_limit=512M`                            | Conservative baseline; no extra harness        | n/a (always available) |
| `roadrunner`| `rr worker -c itests/fixtures/rr-config.php`           | Long-running worker reference; production-shape runtime | `cli-loop` when `rr` is not on PATH (the envelope records the fallback so the trend dashboard can distinguish the populations) |

All three models ultimately exec the same scenario script; the
matrix is about runtime harness, not application code. The
fallback semantics ensure the smoke gate passes on CI hosts
without `rr` installed.

## Layout

| Path           | Owner issue              | Purpose                                                  |
|----------------|--------------------------|----------------------------------------------------------|
| `bin/`         | DE-012 (envelope check), DE-014 (operator wrappers) | Operator-local scripts: `run-envelope-check.php` (DE-012 — `composer itests:envelope` script that runs the smoke scenario and validates the canonical envelope), `dev-up.sh` / `dev-run.sh` (DE-001 / Wave 1 operator-local PHP runtime), and the Wave 7 bash wrappers invoked by Makefile `itests-*` targets (`smoke-scenario.sh` from DE-010 plus the DE-014 wrappers). |
| `Contract/`    | DE-010 (scenario contract), DE-012 (no-amount regex) | `ScenarioInterface`, `ScenarioContext`, `ScenarioResult` (DE-010 — scenario contract types), `NoAmountRegex` (DE-012 — single source of truth for the no-amount pattern shared by the smoke script and `EnvelopeGuard`). |
| `Fixtures/`    | DE-009 (`Operands` / `WorkloadShape`), DE-011 (`FundConverter` stub + `CachedExchangeRateProvider`) | Deterministic PHP-runtime fixtures: `Operands` (operand / currency / multiplier factories), `WorkloadShape` (read-only DTO with `default()` / `smoke()` shapes), `FundConverter` (stub standing in for Wave 2 / ADR-0005), `CachedExchangeRateProvider` (FIFO in-memory cache decorator with hit / miss / eviction counters). |
| `scenarios/`   | DE-010 (base + `decimal_arithmetic`), DE-011 (`currency_conversion`, `fund_converter`, `exchange_rate_cache`) | CLI scenarios: `decimal_arithmetic.php` (DE-010 — `Decimal\Decimal` hot path), `currency_conversion.php` (`Money::convert()` against the in-memory provider), `fund_converter.php` (canonical round-trip via `Fixtures/FundConverter`), `exchange_rate_cache.php` (hit/miss/eviction tracking via `Fixtures/CachedExchangeRateProvider`). The `AbstractScenario` base class plus the PascalCase concrete classes live alongside. |
| `Runner/`      | DE-009 (primitives), DE-012 (envelope builder + guard), DE-013 (parallel runner) | `HighResolutionTimer`, `ProcessMemoryProbe` (DE-009 — runtime primitives consumed by the metrics collector), `MetricsCollector`, `EnvelopeGuard`, `EnvelopeGuardException` (DE-012 — canonical JSON envelope builder + no-amount guard), `parallel.php` (DE-013 — bounded worker pool + worker-model matrix). |
| `reports/`     | DE-009..DE-013           | Per-run JSON artifacts; gitignored (operator-local); ships with `.gitkeep` and an empty `README.md` placeholder. |

Each subdirectory owns a single downstream issue (or a small
contiguous range), and every downstream issue MUST stay inside
its assigned subdirectory. The `Fixtures/` and `Runner/` and
`Contract/` subdirectories use PascalCase to satisfy PSR-4
strict autoloading of `Elrise\Finance\Bundle\Money\Itests\...`;
the `bin/`, `scenarios/`, and `reports/` directories stay
lowercase. The `scenarios/` directory mixes case at the file
level by design: the CLI entry points are lowercase
(`decimal_arithmetic.php`, `currency_conversion.php`, etc.)
and the actual PHP classes are PascalCase
(`AbstractScenario.php`, `DecimalArithmeticScenario.php`) so
PSR-4 strict can locate them. No file under `src/`, `tests/`
(beyond the DE-009 / DE-010 contract tests in
`tests/Contract/Itests/`), `bench/`, `composer.json` runtime
deps, `phpunit.xml.dist`, or `.github/workflows/ci.yml` may be
touched by any Wave 7 commit. The only new workflow file
allowed is `.github/workflows/itests-smoke.yml` (DE-014).

## Invariants

These seven properties are fixed by ADR-0011 § Decision and
enforced by every Wave 7 commit:

1. **Bounded scope:** all files live under `itests/`. No edits to
   `src/`, `tests/`, `bench/`, `composer.json` runtime deps,
   `phpunit.xml.dist`, or `.github/workflows/ci.yml`. New workflow
   file allowed: `.github/workflows/itests-smoke.yml`. The
   `Makefile` and `docs/` may grow with cross-link entries but the
   only file under `itests/` that ships documentation is
   `itests/README.md`.
2. **Self-contained environment:** `itests/bin/` ships operator-
   local bash wrappers (no Docker required for the smoke gate;
   the smoke uses PHP's built-in dev server in a background process
   for the only HTTP-style probe in the bundle, and `proc_open`
   for the parallel runner). When the operator wants a full
   realistic environment, `itests/docker-compose.yml` may bring up
   RoadRunner or FrankenPHP; the CI smoke does not require Docker.
3. **PHP-runtime scenarios:** `itests/scenarios/*.php` are runnable
   as `php itests/scenarios/<name>.php` with structured JSON
   output (one line per scenario run, plus a per-run artifact in
   `itests/reports/`). Scenarios are independent and can be
   composed. The four canonical scenarios are:
   - `decimal_arithmetic.php` — exercises `Decimal\Decimal::plus`,
     `::multipliedBy`, `::quantize` under load;
   - `currency_conversion.php` — exercises the `FundConverter` with
     `externalMultiplier` for Stripe-like (mult=100) and
     Binance-like (mult=100000000) shapes;
   - `fund_converter.php` — exercises the round-trip
     `toCanonical` / `fromCanonical` paths across all rounding
     modes;
   - `exchange_rate_cache.php` — exercises the
     `CachedExchangeRateProvider` decorator with a stub
     `HttpExchangeRateProvider` (no network), measuring hit / miss
     / expiry / eviction paths.
4. **Concurrency-capable:** `itests/runner/parallel.php` drives
   multiple scenario processes via `proc_open` with a bounded worker
   pool. Single-process mode is the default (CI smoke); parallel
   mode is operator-local only.
5. **Worker-model matrix:** the smoke gate runs the same scenarios
   in three worker models in turn: `fpm` (PHP built-in dev
   server behind nginx-style request boundaries), `cli-loop`
   (single long-running PHP process loop), and `roadrunner`
   (RoadRunner binary if present in CI image; otherwise the
   smoke skips that model and reports `skipped: not installed`).
6. **Metrics contract:** `itests/runner/metrics.php` exposes a
   fixed JSON shape per run:
   `{envelope_version, run_id, scenario, worker_model, started_at,
   finished_at, duration_s, ops_per_sec, peak_rss_bytes,
   latency_p50_ms, latency_p95_ms, latency_p99_ms, errors,
   scenario_result: {…}, memory_growth_bytes, gc_runs}`. New
   fields MAY be added (forward-compatible); existing fields MUST
   NOT be renamed.
7. **CI smoke gate:** `.github/workflows/itests-smoke.yml` runs a
   small workload (1k ops per scenario, 1 worker, 3 worker
   models) on every push to `develop` and on PRs into `master`.
   Failure blocks merge; the workflow writes a summary comment on
   the PR with the JSON envelope inlined.

## Status

- Architectural decision: see
  [`docs/adr/0011-integration-load-testing-pipeline.md`](../docs/adr/0011-integration-load-testing-pipeline.md).
- Wave plan: see [`docs/ROADMAP.md`](../docs/ROADMAP.md) (Wave 7
  entry; the `## Test Architecture` table cross-links this
  README).
- 7-issue decomposition (this slice + DE-009..DE-014): see
  [`Issues/open/developer/README.md`](../Issues/open/developer/README.md)
  for the open-issues table.

This directory is intentionally minimal after DE-008 closes.
Every downstream issue adds the files its assigned subdirectory
requires; no issue adds files outside its assignment. The first
slice establishes the layout and the contract; subsequent slices
fill in fixtures, scenarios, the metrics + parallel runner, the
worker-model matrix, and the CI smoke gate.

## Operator-local dev runtime (pre-Wave-7)

The `Dockerfile`, `docker-compose.yml`, and `bin/dev-up.sh` /
`bin/dev-run.sh` were shipped by DE-001 (Wave 1 bootstrap) and
remain in place. They are the **operator-local PHP runtime** for
unit / contract / property-based test suites, and are unrelated
to the Wave 7 load-testing scenarios above.

Quick start:

```bash
# Build the image and confirm BCMath is loaded (one-time)
itests/bin/dev-up.sh

# Run the test / static-analysis / coding-standard suites
itests/bin/dev-run.sh composer test -- --testsuite=Unit
itests/bin/dev-run.sh composer test -- --testsuite=Contract
itests/bin/dev-run.sh composer test -- --testsuite=Property
```

The container is a single `php:8.3-cli-bookworm + ext-bcmath`
service; the repo is bind-mounted so host edits are visible
inside the container without a rebuild. Wave 7 reuses this
runtime as the host for the four canonical scenarios (no
additional Docker services required for the smoke gate).