# Roadmap

## Active Wave

### Wave 0 — Foundation and Contract Baseline

Status: active

Goals:

- establish the package structure and namespace;
- implement a real Symfony Bundle with configuration, extension, service registration, and compiler validation;
- implement the core money and currency contracts;
- define deterministic decimal, scale, and rounding behavior;
- provide a configurable currency registry;
- add unit, contract, integration, benchmark, and failure-mode tests before release.

Acceptance criteria:

- core public interfaces are documented and implemented;
- the package installs as a Symfony Bundle and works with supported Symfony versions;
- arithmetic does not use floating-point operations internally;
- currency mismatch and invalid amount behavior is explicit;
- CI runs static analysis, tests, and reproducible benchmarks;
- container compilation validates configuration and service wiring;
- package installation metadata and release policy are complete;
- high-load acceptance budgets are defined and met for documented workloads.

## Planned Waves

### Wave 1 — Representation Conversion

Implement fund, minor-unit, decimal-string, and external-multiplier conversion with round-trip tests.

### Wave 2 — Exchange Rates

Implement the exchange-rate provider port, deterministic conversion service, and optional caching decorator with graceful cache failure behavior.

### Wave 3 — Symfony Bundle Integration

Implement the complete Symfony Bundle surface: bundle class, configuration tree, extension, service definitions, compiler validation, autoconfiguration, environment-safe defaults, and supported-version integration tests.

### Wave 4 — High-Load Hardening

Benchmark hot paths, validate worker safety, define latency and memory budgets, test cache/provider degradation, and add production observability and release gates.

### Wave 5 — Optional Adapters

Add separately installable Forms, Serializer, Doctrine, and other persistence integrations only after core and bundle contracts are stable.

### Wave 6 — Documentation and Operator Workflow

Polish the operator-facing surfaces: docs review pass, scenario examples, exchange-rate sample wiring. Wave 6 unblocks Wave 7 because the CI smoke gate depends on the documented operator surfaces.

### Wave 7 — Integration Load-Testing Pipeline

Status: done (DE-008 .. DE-014)

Goal: ship the deterministic integration load-testing subsystem
(`itests/`) that closes the high-load acceptance claim from
Wave 0 / Wave 4. Each slice is a single self-contained issue:

- DE-008: `itests/` directory layout and README
- DE-009: PHP-runtime fixtures and metric primitives
  (`Operands`, `WorkloadShape`, `HighResolutionTimer`,
  `ProcessMemoryProbe`)
- DE-010: `decimal_arithmetic` scenario + `AbstractScenario`
  base + `ScenarioInterface` / `ScenarioContext` / `ScenarioResult`
  contract types + `itests/bin/smoke-scenario.sh`
- DE-011: `currency_conversion`, `fund_converter`,
  `exchange_rate_cache` scenarios + `FundConverter` stub +
  `CachedExchangeRateProvider`
- DE-012: `MetricsCollector` (canonical envelope) +
  `EnvelopeGuard` (no-amount guard) + `NoAmountRegex` (single
  source of truth) + `composer itests:envelope` script
- DE-013: bounded worker-pool parallel runner with the
  three-model worker matrix (`fpm` / `cli-loop` / `roadrunner`)
- DE-014: `.github/workflows/itests-smoke.yml` CI smoke gate +
  `bench/README.md` cross-link

The CI smoke gate (`.github/workflows/itests-smoke.yml`) runs
the four canonical scenarios in single-process mode against the
smoke workload shape (100 ops) on every push to `develop` and
every PR into `master` / `develop`. Failure blocks merge.

After DE-014 lands, the bundle is ready for the `v0.1.0` tag
with the `itests-smoke` gate wired into the protected branch.

### Wave 6 — Production Release

Publish compatibility policy, upgrade guidance, operational dashboards, load-test evidence, security review results, and a versioned release checklist.

## Cross-Cutting Tracks

- correctness: decimal arithmetic, scale, rounding, and currency invariants;
- compatibility: public API stability and explicit migration notes;
- observability: domain-level failure context without sensitive amount leakage;
- documentation: every public contract has an example and failure semantics;
- performance: micro-bench arithmetic, registry lookup, conversion, and cache paths before optimization;
- high_load: define p95/p99 latency, throughput, memory, and failure-recovery budgets through both the synthetic bench harness and the integration load-testing pipeline (Wave 7, ADR-0011);
- operations: structured diagnostics, bounded retries, worker compatibility, and safe degradation across PHP-FPM, RoadRunner, FrankenPHP, Swoole, and Symfony Messenger consumers;
- testing: unit + contract + property-based + micro-bench + integration load-testing, all wired into CI with the same quality gate.

## Test Architecture (mirrored from dbal-manager)

The bundle ships three test layers, each with a clear role and a
clear CI gate:

| Layer | Path | Tooling | Purpose | CI gate |
|---|---|---|---|---|
| Unit | `tests/Unit/` | PHPUnit | Pure in-process behaviour tests for value objects, exceptions, and contracts. | required on every push |
| Contract | `tests/Contract/` | PHPUnit | Tests that pin the public API surface (parameter types, return types, exception taxonomy). | required on every push |
| Property-based | `tests/Property/` | PHPUnit + Eris | Randomised invariant tests for the core arithmetic and registry. | required on every push |
| Micro-bench | `bench/` | phpbench/phpbench | Synthetic-shape single-process throughput for the four hot paths. | opt-in (`composer bench`) |
| Integration load-testing | `itests/` | PHP CLI + bash + proc_open | Real-runtime multi-process concurrency signal with a fixed JSON metrics contract. | smoke gate on push to `develop` and PRs into `master` (Wave 7, ADR-0011) [^itests] |

[^itests]: see [`itests/README.md`](../../itests/README.md) for the canonical seven invariants (ADR-0011 § Decision) and the per-subdirectory ownership table.

## Deferred Decisions

- canonical default currency catalog source and update process;
- supported exchange-rate freshness guarantees;
- persistence package boundaries;
- serialization format for trailing zeros and scale preservation;
- whether to ship a hosted trend dashboard for the itests/ reports (defer until one Wave 7 cycle has run).
