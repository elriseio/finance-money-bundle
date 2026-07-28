# Architecture Status

## Goals

- establish a production-grade Symfony Bundle for high-load financial applications;
- prevent precision drift and implicit currency mixing;
- keep the core independent from persistence and transport infrastructure while making Symfony integration first-class;
- make monetary behavior auditable through explicit contracts, benchmarks, load tests, and operational diagnostics.

Canonical package identity (frozen in Wave 0):

- Composer name: `elriseio/finance-money-bundle`.
- PSR-4 root: `Elrise\Finance\Bundle\Money\` (source root `src/`).
- Bundle class: `Elrise\Finance\Bundle\Money\FinanceMoneyBundle`.
- DI extension: `Elrise\Finance\Bundle\Money\DependencyInjection\FinanceMoneyExtension`.
- Companion sub-packages (Wave 5, ADR-0008) follow the same
  `Elrise\Finance\Bundle\Money\<sub>` shape.

The identity is the public name on Packagist; deviations require
a new ADR.

## Key Properties

- repository phase: foundation → active implementation (Wave 0–1 closed, Wave 2+ scheduled);
- target runtime: Symfony Bundle in PHP applications, including high-load and long-running worker deployments;
- source implementation: **in progress** — `Money`, `Currency`, `Decimal`, `ExchangeRateProviderInterface`, `CurrencyRegistry`, `FundConverter`, `Bundle` skeleton all shipped; `MoneyConverter` and scenarios in Wave 7;
- documented components: core money model, currency registry, decimal arithmetic, exchange-rate port, Symfony Bundle integration, `ConversionResult` DTO (DE-021), cross-currency `compare` (DE-020);
- primary risk: high-load budgets and observability hooks not yet wired into CI gates (DE-013, Wave 5).

## Architect Cycles

- review public contracts before each implementation wave;
- update component and contract indexes when boundaries change;
- record an ADR for source-of-truth, persistence, or compatibility decisions;
- review roadmap status after each completed implementation task;
- audit published docs for sanitization contract compliance (no internal project names, no vendor paths, no `default_workspace_path` leaks).

## Captured Trade-offs

- BCMath is preferred over floating-point arithmetic for deterministic decimal behavior.
- Symfony Bundle integration is first-class, while the monetary domain remains portable.
- Framework adapters are separated from the core to preserve portability and keep hot paths predictable.
- Strict currency validation is preferred over implicit fallback in monetary arithmetic.
- Cache may improve latency but cannot become the source of truth for exchange rates.
- High-load readiness requires benchmark and failure-test evidence, not design intent.
- **Exchange-rate providers are injected through DI** — the bundle declares the contract, consumers implement the provider for their jurisdiction (iGaming / Banking / PSP / Crypto). No HTTP parsers (CBR / EBR / NBG / Fixer) live in the core.
- **Per-merchant policy** (markup, currency source, exchange mode, allowlists) is the responsibility of the `psp-router` package, not the monetary core.
- `Money::changeExponent` is intentionally **not** part of the public API — scale is bound to `Currency`, and `Money::convert()` already rescales the amount to the target `Currency::scale()` at the end of conversion. Consumers that need a different scale must construct a new `Money` with the target `Currency` via `Money::of($this->canonicalString(), $newCurrency)`.
- **`symbol` and `name` are consumer-supplied metadata, not part of the public contract.** The `Currency` concrete class carries them as fields with public getters; the `CurrencyInterface` exposes only `code/numericCode/scale/type`. The bundle does **not** ship canonical symbols in any catalogue, registry, JSON resource, or default. Bundle core never calls `$currency->symbol()` — symbols do not participate in arithmetic, conversion, or formatting. Hosts register their own symbols at the UI edge (typically via Symfony Intl or per-locale lookup) and pass them as parameters to `Money::beautify(string $value, int $precision, string $symbol): string`.
- **No default currency registry.** `CurrencyRegistry` is generic in-memory storage. The bundle ships no canonical data — no JSON catalogue, no default seed, no symbol registry. Host applications populate the registry at boot time via `CurrencyRegistry::mutable()->register(...)` (or `CurrencyRegistry::fromCatalogue(...)` for an immutable seed).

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

## Wave 0 → Wave 1 Contract Extensions (DE-020 / DE-021 / DE-022)

Three contract extensions landed in Wave 0, all under ADR-0004
(`docs/adr/0004-money-value-object-contract.md`):

- **DE-020 — `Money::compare` with optional `ExchangeRateProviderInterface`** —
  signature `compare(MoneyInterface $other, ?ExchangeRateProviderInterface $provider = null): int`.
  Single-arg call unchanged (currency mismatch → exception). When
  `$provider` is non-null and currencies differ, `$other` is
  converted into `$this->currency` via `Money::convert()` and the
  amounts compared. Reuses the existing `Money::convert()` path;
  no new provider contract.
- **DE-021 — `ConversionResult` DTO** — `final readonly class` with
  `(public Money $from, public Money $to, public string $rate,
  public ?string $source, public ?DateTimeImmutable $at)`.
  `Money::convertWithMetadata()` returns `ConversionResult`;
  `ExchangeRateProviderInterface::rateWithMetadata()` is the
  metadata-bearing provider method (each implementation supplies
  its own body — PHP 8.x does not support default method bodies in
  interfaces).
- **DE-022 — `Money::changeExponent` rejected (Path A)** — see
  Captured Trade-offs above. ADR-0004 carries the rejection
  rationale. No code change; existing test suite untouched.

## Sanitization Audit (2026-07-27)

Per the output-sanitization contract, the architect audited all
public docs for leaks of internal project names and vendor paths:

- Zero matches for `aramuz`, `marfatech`, `itech`, `MARFA`, `MarfaTech`,
  `dashboard/common/components/`, `<vendor>/yii-currency-converter/`,
  `FundConverterService`, `FundToFloatTransformer`, `CurrencyConvertor.php`
  after the audit cycle.
- Four ADRs sanitized: ADR-0002, ADR-0003, ADR-0005, ADR-0008 —
  production-class names and vendor paths replaced with generic
  industry-precedent language.
- `README.md` Acknowledgements section stripped of internal
  project names per the public-artifact contract.
- The sanitization contract is captured as Section 12 of
  [`docs/PRODUCTION_READINESS_CHECKLIST.md`](../../PRODUCTION_READINESS_CHECKLIST.md).

## Open Questions

- ~~Which currency catalog is authoritative for releases?~~ Resolved by ADR-0012.
- ~~Which rounding modes are supported by each operation?~~ Resolved by ADR-0013.
- Which optional adapters belong in separate packages? (Partially answered by ADR-0008; serializer/forms/doctrine remain scheduled for Wave 5.)
- ~~When does the high-load throughput gate become blocking?~~ Resolved by ADR-0015.
- Serialization format for cross-process payloads (trailing zeros, scale preservation): resolved by ADR-0014 for JSON; binary formats deferred to the serializer sub-package.

## Last Updated

2026-07-28 — ADR-0017 added alongside the SPECS for `finance-exchange-rate-providers` and `finance-currency-list`. ADR-0017 mirrors ADR-0012 v2's architectural pattern (hard invariant + sub-package contract + suggest block). The exchange-rate providers sub-package ships concrete implementations of the existing `ExchangeRateProviderInterface` plus a Symfony Bundle for auto-tagging via the existing `finance_money.exchange_rate_provider` DI tag. Freshness policy (`StaleRateException` via `FreshnessChecker`) and caching decorator (`CachedExchangeRateProvider`) are part of the sub-package contract; both are deferred to v1.0.0 of the sub-package, not the bundle core. The bundle's core composer `require` block remains constrained to never depend on either sub-package.

2026-07-28 — ADR-0012 v2 lands within the same architect pass as v1: the third-party `umpirsky/currency-list` proposal is retracted (upstream abandoned) and replaced with a first-party sub-package contract. Bundle core behaviour is unchanged; the bundle composer's `require` block is constrained to never depend on the sub-package. Production-readiness checklist blocker #14 was updated to reflect that ADR-0012 v2 pins the contract, not the physical sub-package shipping.

2026-07-28 — five ADRs drafted in a single architect pass to close deferred decisions from Wave 0 readiness audit and Wave 1 contract gap analysis:
- ADR-0012 currency catalog governance (first-party sub-package `elriseio/finance-currency-list` as `suggest`, factory `CurrencyRegistry::fromExternalCatalogue`; v1 umpirsky-based proposal retracted same session after the upstream was confirmed abandoned)
- ADR-0013 rounding-mode contract (per-operation default table; `?RoundingMode` parameter on divide/multiply/convert)
- ADR-0014 serialization round-trip contract (canonical `{amount, currency}` JSON, binary forward shape reserved)
- ADR-0015 promote high-load bench from advisory to blocking (`bench/baseline.json` capture-compute lifecycle, `±10%` tolerance, monthly + release-gate cadence)
- ADR-0016 `MoneyAllocator` service (separate class preserving `Money::allocate(int)` verbatim; `byRatios` + `toTargets`)
Index updated in `docs/adr/README.md`. Open questions reduced from five to two pending items.

2026-07-27 — initialized architecture documentation for the empty package repository.

2026-07-27 — DE-006 lands the Wave 1 static-analysis baseline: PHPStan level 8 with custom BCMath call guard, PSR-12 + bundle-specific hot-path sniffs (no `float`, value-object immutability), `bench/DecimalBench.php` advisory harness, `composer guard` script, and `make pre-prompt-publish` Make target.

2026-07-27 — Wave 0 readiness audit authored [`README.md`](../../README.md) (production-grade, ~250 lines, sanitized) and [`docs/PRODUCTION_READINESS_CHECKLIST.md`](../../PRODUCTION_READINESS_CHECKLIST.md) (12 sections, 92 items: 67 ready / 9 partial / 16 missing). Initial audit closed **DE-019** (LSP type-resolution diagnostics) as the only Wave-0 blocker.

2026-07-27 — Sanitization contract enforced: zero internal-project names or vendor paths in public docs; four ADRs sanitized (ADR-0002, ADR-0003, ADR-0005, ADR-0008); README Acknowledgements section rewritten generically.