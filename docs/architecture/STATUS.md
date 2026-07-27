# Architecture Status

## Goals

- establish a production-grade Symfony Bundle for high-load financial applications;
- prevent precision drift and implicit currency mixing;
- keep the core independent from persistence and transport infrastructure while making Symfony integration first-class;
- make monetary behavior auditable through explicit contracts, benchmarks, load tests, and operational diagnostics.

Canonical package identity (frozen in Wave 0):

- Composer name: `elriseio/finance-money-bundle`.
- PSR-4 root: `Elrise\Finance\Bundle\Money\` (source root `src/`).
- Bundle class: `Elrise\Finance\Bundle\Money\ElriseFinanceMoneyBundle`.
- DI extension: `Elrise\Finance\Bundle\Money\DependencyInjection\ElriseFinanceMoneyExtension`.
- Companion sub-packages (Wave 5, ADR-0008) follow the same
  `Elrise\Finance\Bundle\Money\<sub>` shape.

The identity is the public name on Packagist; deviations require
a new ADR.

## Key Properties

- repository phase: foundation;
- target runtime: Symfony Bundle in PHP applications, including high-load and long-running worker deployments;
- source implementation: not started;
- documented components: core money model, currency registry, decimal arithmetic, exchange-rate port, Symfony Bundle integration;
- primary risk: public arithmetic, Bundle configuration, and high-load budgets are not yet frozen by executable tests.

## Architect Cycles

- review public contracts before each implementation wave;
- update component and contract indexes when boundaries change;
- record an ADR for source-of-truth, persistence, or compatibility decisions;
- review roadmap status after each completed implementation task.

## Captured Trade-offs

- BCMath is preferred over floating-point arithmetic for deterministic decimal behavior.
- Symfony Bundle integration is first-class, while the monetary domain remains portable.
- Framework adapters are separated from the core to preserve portability and keep hot paths predictable.
- Strict currency validation is preferred over implicit fallback in monetary arithmetic.
- Cache may improve latency but cannot become the source of truth for exchange rates.
- High-load readiness requires benchmark and failure-test evidence, not design intent.

## Open Questions

- Which currency catalog is authoritative for releases?
- Which rounding modes are supported by each operation?
- What compatibility policy applies when currency metadata changes?
- Which optional adapters belong in separate packages?

## Last Updated

2026-07-27 — initialized architecture documentation for the empty package repository.
