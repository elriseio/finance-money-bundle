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

## Static Analysis Baseline (DE-006)

The Wave 1 hot path is guarded by a static-analysis baseline that
fails the build on any regression. The baseline is locked at:

- **PHPStan**: `level: 8` over `src`, `tests`, `bench`; custom rule
  `ForbiddenBcFunctionInDecimalRule` blocks direct `bcdiv`,
  `bcmod`, `bcscale` calls in `Decimal\` outside the dedicated
  `Decimal\Math` facade. `phpstan-baseline.neon` documents the
  allow-list surface (empty by design; the rule class itself
  permits `Decimal\Math`).
- **PHPCS**: PSR-12 baseline plus two custom sniffs wired through
  the `Money` standard at `tests/Rules/Money`:
  - `Money.HotPath.NoFloatOnMoneyHotPath` fails on any `float`
    parameter, return type, or property under `src/Money.php`,
    `src/Currency/`, or `src/Decimal/`.
  - `Money.HotPath.ImmutabilityGuard` fails if a value object in
    `src/Money.php`, `src/Currency/Currency.php`, or
    `src/Decimal/Decimal.php` is missing `final` or `readonly`,
    declares a non-readonly property, or exposes a public setter
    (static methods are not flagged; they do not mutate instance
    state).
- **Bench**: `bench/DecimalBench.php` measures `Decimal::plus`
  throughput at scale 8 via `phpbench/phpbench`. The harness is
  advisory at this stage; the hard throughput gate ships with
  Wave 4 (ADR-0009).
- **Single-command gate**: `composer guard` runs PHPStan + PHPCS
  end-to-end (including the custom sniffs); wired into the
  `make pre-prompt-publish` Make target.
- **Test coverage**: `tests/Unit/Guard/HotPathSniffTest` boots
  the sniffs against in-memory fixtures via `DummyFile` and
  asserts the broken-sample/clean-sample contract.

## Open Questions

- Which currency catalog is authoritative for releases?
- Which rounding modes are supported by each operation?
- What compatibility policy applies when currency metadata changes?
- Which optional adapters belong in separate packages?

## Last Updated

2026-07-27 — initialized architecture documentation for the empty package repository.

2026-07-27 — DE-006 lands the Wave 1 static-analysis baseline: PHPStan level 8 with custom BCMath call guard, PSR-12 + bundle-specific hot-path sniffs (no `float`, value-object immutability), `bench/DecimalBench.php` advisory harness, `composer guard` script, and `make pre-prompt-publish` Make target.
