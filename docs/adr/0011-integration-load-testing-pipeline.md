---
project_slug: finance-money-bundle
doc_slug: adr_0011_integration_load_testing_pipeline
doc_type: architecture_decision_record
applicable_roles: [architect, developer]
version: 1
status: proposed
date: 2026-07-27
supersedes: null
related: [adr_0009, adr_0010]
tags: [load_testing, integration, itests, php_runtime, ci_smoke, bounded_scope, high_load, wave_7]
---

# ADR-0011: Integration Load-Testing Pipeline under itests/

## Status

Proposed (target: accepted at end of Wave 7 in `docs/ROADMAP.md`).

## Context

The bundle is a financial library; it ships no standalone application and no public HTTP surface. The micro-benchmark layer (`bench/`, run by `phpbench/phpbench`) covers single-process throughput on synthetic shapes, but it does not exercise:

1. **Multi-process concurrency.** No `proc_open`-based worker pool, no contention, no per-worker envelope.
2. **Real PHP runtime pressure.** Memory growth, peak RSS, opcache effects, JIT warm-up, GC pressure under sustained load.
3. **Worker-safety regressions.** Long-running worker models (RoadRunner, FrankenPHP, Swoole, Symfony Messenger) accumulate state across requests; a memory leak in the hot path would be invisible to a single-process micro-benchmark.
4. **CI gate for high-load claims.** ADR-0009 sets p95/p99 latency and memory budgets; a CI gate is required to keep the budget honest.
5. **Soak and burst profiles.** Sustained load over minutes is impossible to express in a micro-benchmark.

A reference pattern exists in the operator's local sibling bundle:
the dbal-manager ships a self-contained `itests/` subsystem (12
sub-issues, AR-040..AR-051) with a fixed JSON metrics contract, a
bounded worker-pool runner, and a CI smoke gate. That subsystem
brings up MySQL 8.4 and PostgreSQL 16 through `docker compose`. The
finance-money-bundle has no external DB dependency, so the
adaptation replaces the SQL scenarios with PHP-runtime scenarios.

## Decision

Adopt an integration load-testing pipeline as a new project
subsystem, fully contained under `itests/`. The subsystem has seven
mandatory properties:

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

## Alternatives

### A. Extend phpbench with concurrency

`phpbench/phpbench` does not natively support multi-process
workers. Cost: fights the framework, no structured metrics, no
worker-model matrix, no CI smoke gate. Rejected: phpbench is the
wrong tool for this workload; it is kept for the synthetic-shape
micro-bench layer (`bench/`) and the two layers complement each
other.

### B. Add a Symfony app and run k6 / Locust / Gatling

Out of scope: the project ships no app, no route map, no HTTP
surface. Adding one would change the project's identity (from
bundle to bundle-with-app). Rejected: scope creep.

### C. Do nothing; rely on micro-bench + manual runs

Current state of ADR-0009 alone. Rejected: the gap is concrete (no
multi-process signal, no worker-model coverage, no CI gate), and
the bundle's own positioning ("designed for high-load systems")
is undermined by an absence of load evidence.

### D. Use a hosted LT service (k6 Cloud, Blackfire)

Operator-local cost and external dependency for a library that
runs on every consumer's own runtime. Rejected: violates the
self-hostable property of the LT pipeline.

## Consequences

Positive:

- Concrete multi-process and worker-model load evidence for the
  four canonical scenarios on `fpm`, `cli-loop`, and (when
  available) `roadrunner`.
- Reusable JSON metrics format enables regression detection in CI
  and paves the way for a future trend dashboard.
- New `itests/` subsystem is independent from `tests/` and
  `bench/`, so failures do not block the unit-test pipeline.

Negative:

- New subsystem increases repo surface area (≈ 18 files across
  7 sub-issues). Mitigated by strict scope: `itests/` only.
- CI smoke runtime: each scenario takes ~30s per worker model; the
  full smoke is ~3 min. Mitigated by gating smoke on push to
  `develop` and PRs to `master`; the full multi-process run is
  opt-in via `workflow_dispatch`.
- Parallel mode requires the `pcntl` extension on the host; the
  smoke falls back to `stream_select` when pcntl is unavailable.

## Decomposition

The 7 sub-issues live in `Issues/open/developer/` with `DE-`
prefix (architect as author) per `AGENT_ISSUE_NAMING_CONVENTIONS.md`.
Each sub-issue is bounded to one commit per
`docs/agent_context/TASK_PLANNING_GUIDE.md`:

| Issue | Title | Layer |
|---|---|---|
| DE-008 | itests/ directory layout and README | docs + layout |
| DE-009 | PHP-runtime fixtures and metric primitives | infra + fixtures |
| DE-010 | `decimal_arithmetic` scenario + scenario base | scenario |
| DE-011 | `currency_conversion`, `fund_converter`, `exchange_rate_cache` scenarios | scenario |
| DE-012 | Metrics collector (fixed JSON contract) | infra |
| DE-013 | Parallel runner with bounded worker pool and worker-model matrix | infra |
| DE-014 | `.github/workflows/itests-smoke.yml` + Makefile itests-* | ci + docs |

## Cross-References

- `bench/README.md` — synthetic-shape micro-bench layer; the two
  layers share the `BENCH_DATABASE_URL`-style env var convention
  (renamed to `ITESTS_*` for the runtime scenarios) and a
  one-paragraph cross-link.
- `docs/adr/0009-high-load-runtime-guarantees.md` — the budget
  side; this ADR is the evidence side.
- `docs/ROADMAP.md` — Wave 7 entry; closes the loop on the
  high-load claim.
- `Issues/open/developer/DE-008_*` through `DE-014_*` — the
  sub-issue decomposition.
- The dbal-manager `itests/` subsystem (AR-040..AR-051, ADR-0004
  in that project) is the structural reference; this ADR is the
  runtime-domain adaptation.
