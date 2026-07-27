# Changelog

All notable changes to `elriseio/finance-money-bundle` are documented
in this file. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

The composer name is `elriseio/finance-money-bundle` (PSR-4 root
`Elrise\Finance\Bundle\Money\`). Packagist canonical URL:
<https://packagist.org/packages/elriseio/finance-money-bundle>.

## [1.0.0]() (2026-07-27) — Initial stable release

### Added

- **`Money` value object** (`final readonly class`) with `final readonly`-backed immutable state, BCMath-precise amount string, and the full arithmetic surface: `plus`, `minus`, `multipliedBy`, `dividedBy`, `allocate`, `compare`. Static factories `of(string|int|float, CurrencyInterface|string)` and `zero(CurrencyInterface|string)`; `__toString()` and `toFloat()` accessors.
- **`Currency` value object** (`final readonly class`) with code, scale, type (`Fiat` / `Crypto` / `Custom`), symbol, and name.
- **`CurrencyType` enum** (`Fiat = 'fiat'`, `Crypto = 'crypto'`, `Custom = 'custom'`) — separates the registry's lookup semantics from the consumer's display logic.
- **`CurrencyRegistry`** — generic in-memory registry. The bundle ships **no default registry**; host applications populate at boot time via `CurrencyRegistry::mutable()->register(...)` (or `CurrencyRegistry::fromCatalogue(...)` for an immutable seed). Methods: `has`, `get`, `tryGet`, `all`, `byType`, `register`. The bundle does not own currency data.
- **`Decimal` engine** — BCMath-only facade. Custom PHPStan rule `ForbiddenBcFunctionInDecimalRule` blocks direct `bcdiv`, `bcmod`, `bcscale` calls in `Decimal\` outside `Decimal\Math`.
- **`FundConverter`** with `externalMultiplier` parameter — float ↔ string ↔ int ↔ fund for PSP cents, crypto satoshi, and virtual-currency units. Methods: `convertFloatToFund`, `convertStringToFund`, `convertFundToFloat`, `convertFundToString`, `convertIntToFund`, `convertFundToInt`, `fundToFundConvert`, `beautify`, `roundString`, `numberFormatString`.
- **`ExchangeRateProviderInterface`** — DI-only contract; the bundle ships the `InMemoryExchangeRateProvider` test stub only.
- **`MoneyConverter`** service — converts between currencies via `ExchangeRateProviderInterface`; supports bulk operations (`convertAll`, `sum`).
- **`ConversionResult` DTO** (`final readonly class`) — `(Money $from, Money $to, string $rate, ?string $source, ?DateTimeImmutable $at)`. Returned by `Money::convertWithMetadata()`. The provider-side `rateWithMetadata()` method exposes the metadata-bearing path.
- **Cross-currency `Money::compare(MoneyInterface $other, ?ExchangeRateProviderInterface $provider = null): int`** — single-arg call preserves existing behaviour (currency mismatch → exception); non-null provider enables cross-currency comparison via `Money::convert()`.
- **`MoneyFormatter`** — locale-aware formatting through `\NumberFormatter` (ext-intl).
- **Symfony Bundle** — `elrise_finance_money` config key, services auto-wired, attribute-based registration (`#[AsCurrency]`), `ValidateConfigurationPass` compiler pass. Flex manifest ships at `manifest.json`.
- **Strict exception taxonomy** — `CurrencyMismatchException`, `MathScaleException`, `UnknownCurrencyException`, `ExchangeRateUnavailableException`, `InsufficientFundsException`, `ExchangeRateNotFoundException`, `InvalidAmountException`, `InvalidExternalMultiplierException`, `FundConversionOverflowException`, `CurrencyBundleUnavailableException`, `DivisionByZeroException`, `ImmutableRegistryException`, `BcmMathUnavailableException`, `DomainException`. Every domain exception implements `errorCode()` for structured logging.

### Tests

- **Unit** suite (`tests/Unit/`) — 100% of public-method happy path; arithmetic invariants; PHPUnit 11.5+.
- **Contract** suite (`tests/Contract/`) — public-interface invariants; cross-implementation consistency for `Money`, `Currency`, `Decimal`, `FundConverter`, `MoneyConverter`, `ExchangeRateProviderInterface`, `CurrencyRegistryInterface`, `MoneyFormatterInterface`.
- **Property-based** suite (`tests/Property/`) — Eris-driven fuzzing for round-trip invariants (`add(a, b) == add(b, a)`, `multiply(a, 1) == a`, `allocate(n) sums to original`, `fromCanonicalString(toCanonicalString(x)) == x`).
- **Integration** suite (`itests/`) — real Symfony container, in-memory rate provider, scenario runners (`decimal_arithmetic`, `currency_conversion`, `fund_converter`, `exchange_rate_cache`).
- **Benchmark** suite (`bench/`) — phpbench micro-benchmarks for hot-path budgets.
- **Failure-mode** suite (`itests/FailureMode/`) — cache-down, provider-down, BCMath-scale-overflow.

### Quality gates

- **PHPStan level 8** with `ergebnis/phpstan-rules` and custom rule `ForbiddenBcFunctionInDecimalRule`.
- **PHPCS PSR-12** with custom `Money` standard and two sniffs:
  - `Money.HotPath.NoFloatOnMoneyHotPath` — fails on `float` parameter, return type, or property under `src/Money.php`, `src/Currency/`, `src/Decimal/`.
  - `Money.HotPath.ImmutabilityGuard` — fails if a value object is missing `final` / `readonly`, declares a non-readonly property, or exposes a public setter.
- **`composer guard`** — single-command gate wired into `make pre-prompt-publish`.

### Documentation

- `README.md` — production-grade (~250 lines): badges, requirements, installation, quick start, configuration, sub-packages, quality gates, testing matrix, performance budgets, production deployment, compatibility matrix.
- `docs/PRODUCTION_READINESS_CHECKLIST.md` — 12 sections, 92 items; release-tag gate.
- `docs/architecture.md` + `docs/architecture/STATUS.md` — architecture overview and live status document.
- `docs/ROADMAP.md` — Wave 0 → Wave 7 schedule.
- `docs/RUNBOOK.md` — first-30-minutes triage.
- `docs/adr/` — 11 architecture decision records (ADR-0001 through ADR-0011). All sanitized 2026-07-27: no internal project names or vendor paths exposed.
- `docs/components/money.md` + `docs/contracts/money.md` — component and contract indexes.
- `docs/operations/property-based-tests.md` — operations handbook (sample entry).

### Compatibility

- PHP 8.3, 8.4, 8.5 (PHP 8.2 explicitly unsupported — bundle uses `final readonly class`, enum cases, typed constants).
- Symfony 7.x and 8.x.
- `ext-bcmath` mandatory.
- `ext-intl` optional (used by `MoneyFormatter` only).

### Notes

- The bundle is published as `elriseio/finance-money-bundle` on Packagist. The PSR-4 root namespace is `Elrise\Finance\Bundle\Money\`. The Bundle class is `Elrise\Finance\Bundle\Money\FinanceMoneyBundle`.
- `InMemoryExchangeRateProvider` is shipped in the core for tests only; consumers must register a real `ExchangeRateProviderInterface` implementation via DI for production use. Concrete rate providers (`CbrRateProvider`, `EcbRateProvider`, …) live in the optional companion package `elriseio/finance-money-exchange-rate`.
- The per-merchant policy surface (`exchange_mode`, `exchange_markup`, `currency_source`, allowlists) is intentionally out of scope; it belongs in the separate `psp-router` package.