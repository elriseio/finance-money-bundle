---
project_slug: finance-money-bundle
doc_slug: adr_0017_exchange_rate_providers_sub_package
doc_type: architecture_decision_record
applicable_roles: [architect]
version: 1
status: proposed
date: 2026-07-28
supersedes: null
related: [adr_0008, adr_0009, adr_0012_currency_catalog_governance]
tags: [exchange_rate, providers, sub_package, optional, first_party, http_client, symfony, freshness, cbr, ecb, binance]
---

# ADR-0017: Exchange-Rate Providers as a First-Party Optional Sub-Package

## Status

Proposed (target: accepted at end of Wave 2, paired with the
first `finance-exchange-rate-providers` v1.0.0 tag).

## Context

The bundle exposes `ExchangeRateProviderInterface`
(`src/Contract/ExchangeRateProviderInterface.php`):

```php
public function getRate(Currency $from, Currency $to, DateTimeImmutable $at): ?Decimal;
public function rateWithMetadata(Currency $from, Currency $to, DateTimeImmutable $at): ConversionResult;
```

The Symfony DI compiler pass
`src/DependencyInjection/Compiler/ExchangeRateProviderPass.php`
selects the highest-priority service tagged
`finance_money.exchange_rate_provider` and aliases it as the
default `ExchangeRateProviderInterface` autowire target.

The bundle ships exactly one implementation:
`InMemoryExchangeRateProvider` (tagged priority `0`). No
HTTP-backed implementation lives in the core. Production hosts
must bring their own provider:

- a bank / PSP running an internal FX feed;
- a third-party paid API (Fixer, OpenExchangeRates,
  CurrencyLayer) requiring an API key;
- a public central-bank feed (CBR, ECB, NBG, NBU);
- a public crypto exchange (Binance, Kraken).

The contract surface (the interface + the DI tag) is stable
in 1.x. What changes per host is the concrete implementation.
At least three concrete providers are needed to validate that
the contract is host-extensible in practice. This ADR commits
the bundle to shipping those providers in a first-party
sub-package, mirroring the architectural pattern that
ADR-0012 v2 established for the catalogue data.

Five precedents inform the split:

- **Symfony HttpClient**: a first-party Symfony component that
  every Symfony host already pulls in transitively. Bolting on
  HTTP-capable providers from the core would either inflate
  the bundle's `require` block (per ADR-0009 § "Worker safety"
  — every byte of runtime state under load counts) or create
  a transitive dependency conflict for non-Symfony hosts.
- **`moneyphp/money`**: ships the contract and a generic
  HTTP client adapter; concrete providers (CBR, ECB, etc.)
  live in a separate ecosystem. The split is intentional and
  survives a decade of production use.
- **Doctrine**: ships the contract; concrete drivers
  (MySQL, PostgreSQL, SQLite) ship separately. The driver
  isolation is what kept Doctrine compatible with new PHP
  versions through transitional periods.
- **`league/currency-exchange`**: ships a hand-picked set of
  providers in the core; consumers add their own. We diverge
  deliberately: shipping providers in the core couples the
  bundle's release cadence to upstream APIs that change
  without notice.
- **Previous bundle architecture (ADR-0008)**: optional
  adapters already live in separate sub-packages. The
  providers are a new instance of that pattern, applied to a
  port that was always meant to be host-extended.

The hard invariant is the same as ADR-0012 v2 § 1: the
core bundle's `composer.json` MUST NOT declare the
sub-package in `require` or `require-dev`. The core continues
to ship `InMemoryExchangeRateProvider` as the default so
the bundle works without the sub-package installed. The
sub-package is referenced only in the core's `suggest`
block, alongside the catalogue package from ADR-0012 v2.

## Decision

### 1. Hard invariant: the core works without the sub-package

`elriseio/finance-money-bundle/composer.json` MUST NOT declare
`elriseio/finance-exchange-rate-providers` in `require` or
`require-dev`. The sub-package is referenced only in the
`suggest` block (per § 5 below).

The bundle's integration test matrix MUST include two lanes:

- **Without sub-package:** core is installed alone; the
  `InMemoryExchangeRateProvider` is the only
  `ExchangeRateProviderInterface` autowired; conversion
  tests rely on its pre-populated rates.
- **With sub-package:** the sub-package is installed alongside
  the core; `ExchangeRateProvidersBundle` auto-tags the
  enabled providers at compile time; the core's
  `ExchangeRateProviderPass` selects the highest-priority
  one as the alias.

Both lanes MUST be green on the same `main` revision. Drift
between the lanes is a release blocker.

### 2. Core ships no concrete HTTP provider

The bundle composer manifest carries no HTTP client
dependency, no Symfony DI entry for an HTTP-backed provider,
no third-party data fetcher. The core's
`InMemoryExchangeRateProvider` is sufficient for unit tests
and for hosts that pre-load rates through their own channel.

This commitment is consistent with the broader bundle
position that the core "ships no catalogues, no fixtures, no
real-world data" (cross-link `docs/architecture/STATUS.md`
"Captured Trade-offs").

### 3. The contract surface: the existing DI tag

The contract that the sub-package MUST satisfy is the existing
Symfony DI tag `finance_money.exchange_rate_provider`,
declared as a constant in
`src/DependencyInjection/Compiler/ExchangeRateProviderPass.php`:

```php
public const TAG_NAME = 'finance_money.exchange_rate_provider';
public const INTERFACE = ExchangeRateProviderInterface::class;
```

A sub-package provider class:

- implements `ExchangeRateProviderInterface`;
- is registered as a Symfony service in
  `src/Resources/config/services.php` (in the sub-package's
  Symfony Bundle);
- carries the tag `finance_money.exchange_rate_provider` with
  an integer `priority` attribute (default `100` for the
  sub-package's providers; the core's
  `InMemoryExchangeRateProvider` retains `0`).

The tag name, the tag's priority semantics, and the aliasing
behavior of `ExchangeRateProviderPass::process()` are
core-stable. The sub-package carries implementation; the
core carries the selection mechanism. This invariant
preserves the round-trip safety from
`src/DependencyInjection/Compiler/ExchangeRateProviderPass.php`:
a future change in how the alias is selected would be a core
change with full test coverage, not a silent regression in
provider selection.

### 4. Sub-package contract

The sub-package lives at
`elriseio/finance-exchange-rate-providers`, PSR-4 root
`Elrise\Finance\ExchangeRateProviders\`. It declares one
hard requirement on `elriseio/finance-money-bundle:^1.0` and
on `symfony/http-client:^7.0||^8.0`. It ships:

- Three concrete providers for v1.0.0:
  - `Elrise\Finance\ExchangeRateProviders\Provider\CbrRateProvider`
    for the Central Bank of Russia daily-rates endpoint;
  - `Elrise\Finance\ExchangeRateProviders\Provider\EcbRateProvider`
    for the European Central Bank daily reference rates
    (with EUR cross-rate composition);
  - `Elrise\Finance\ExchangeRateProviders\Provider\BinanceRateProvider`
    for Binance public spot rates;
- One cache decorator
  `Elrise\Finance\ExchangeRateProviders\Decorator\CachedExchangeRateProvider`
  wrapping any other provider with a TTL cache (PSR-6 + Symfony
  Cache adapter);
- One freshness policy:
  - `FreshnessChecker` (PSR-20 clock; Symfony Clock by default);
  - `StaleRateException` raised when a provider's
    sampled-at timestamp is older than the configured
    `max_age_seconds`;
- One Symfony Bundle
  `Elrise\Finance\ExchangeRateProviders\Bundle\ExchangeRateProvidersBundle`
  that auto-tags the enabled providers in
  `src/Resources/config/services.php`;
- A per-provider Configuration tree (`Configuration.php`,
  `ExchangeRateProvidersExtension.php`) so hosts enable /
  disable / prioritise providers via
  `config/packages/finance_exchange_rate_providers.yaml`
  without touching PHP code;
- A unit + contract + functional (HTTP-mocked) test matrix
  covering all three providers and the decorator.

The sub-package is versioned in lockstep with the core
(`x.y.z` aligned releases, per ADR-0008).

### 5. `suggest` block

The core `composer.json` `suggest` block grows by one entry:

```json
"suggest": {
    "elriseio/finance-currency-list": "Bootstrap CurrencyRegistry from a curated, first-party ISO 4217 list (no third-party dependency).",
    "elriseio/finance-exchange-rate-providers": "Concrete ExchangeRateProviderInterface implementations (CBR, ECB, Binance) with Symfony DI autoconfiguration. Optional; bundle works without it via InMemoryExchangeRateProvider."
}
```

The block does not reference any abandoned upstream package.

### 6. Freshness policy contract

The sub-package's `FreshnessChecker` ships as part of the
sub-package's public API. The freshness window is per-host
configurable through the Symfony Bundle's `Configuration`.
The contract guarantees:

- a provider that detects a stale sample raises
  `StaleRateException` (a domain exception extending the core's
  `DomainException` base) carrying the provider name and the
  observed staleness in seconds;
- a provider that fails to reach its upstream raises
  `ProviderUnavailableException` (also extending
  `DomainException`), carrying the upstream URL and the HTTP
  status code when available;
- a provider that reaches its upstream but receives a malformed
  body raises `MalformedResponseException`, carrying the
  request URL and a parser-specific hint;
- a provider that simply does not know a pair (`getRate()`
  returns `null`) does so silently, per the existing core
  contract; the consuming `Money::convert()` translates the
  null into `ExchangeRateUnavailableException`.

The exception taxonomy is part of the sub-package contract,
not the core. Adding new exception classes in the sub-package
is non-breaking; removing or renaming them is breaking.

### 7. Drift detection

A new CI job `.github/workflows/provider-drift.yml` runs
weekly and posts a tracking issue when an upstream provider
changes its schema (XML layout, JSON shape, endpoint path).
The job:

1. pulls the production composer lockfile in CI;
2. invokes each provider's `Provider::probeSchema(): SchemaFingerprint`
   helper (a future addition; out of scope for v1.0.0);
3. compares the fingerprint against the committed baseline
   under `Resources/drift-baselines.json`;
4. on drift: opens a GitHub issue tagged
   `provider-drift`, assigns the package maintainer, and
   exits 1.

The drift job is informational and does not block the
release. The contract is that the maintainer is notified and
acts within one upstream amendment cycle (typically days for
crypto exchanges; weeks for central-bank holiday-effect
adjustments).

### 8. No HTTP retry / circuit breaker in v1.0.0

The sub-package does not ship retry or circuit-breaker logic
in v1.0.0. Hosts that need retry configure
`symfony/http-client` (or another PSR-18 transport) with the
desired retry policy; hosts that need a circuit breaker wrap
the provider in their own decorator. A future minor release
MAY add a `RetryableExchangeRateProvider` decorator gated by
a follow-up ADR.

### 9. No paid providers in v1.0.0

The v1.0.0 providers are key-less public endpoints. Adding
Fixer / OpenExchangeRates / CurrencyLayer requires API-key
plumbing and is deferred to v1.1, gated by an ADR follow-up
that defines the API-key SPI (per-provider env-var contract,
or generic, or shared). The pattern used in v1.1 SHOULD
generalise the v1.0.0 shape rather than freeze per-provider
key plumbing.

### 10. Test surface

The sub-package's test surface lives in its own repository
and its own CI matrix. The contract surface that the core
inherits is:

- every shipped provider implements
  `ExchangeRateProviderInterface` and round-trips the
  exchange-rate contract through
  `ExchangeRateProviderContractTest`;
- every shipped provider carries the
  `finance_money.exchange_rate_provider` DI tag;
- `ExchangeRateProvidersBundle::loadExtension` registers the
  enabled providers without host-side code change;
- functional tests cover at least one recorded fixture per
  provider (XML or JSON, see SPECS § 5.4);
- the sub-package's hot path never receives a float parameter
  (PHPCS sniff, mirror of the core's
  `Money.HotPath.NoFloatOnMoneyHotPath` rule adapted to the
  providers namespace).

### 11. Documentation surface

- `README.md` (in the sub-package) carries a "Quickstart"
  section showing the four-line Symfony config and the
  four-line consumer `Money::convert()` call;
- A "Provider comparison" table summarises each v1.0.0
  provider: source, refresh cadence, default scale, default
  priority, default freshness window, requires-key;
- A "Custom provider" section shows how to write a host-side
  `ExchangeRateProviderInterface` implementation and tag it
  from the host's `services.yaml`;
- The parent project's `docs/components/exchange-rate-provider.md`
  cross-links the sub-package's `README.md` and this ADR.

## Alternatives

1. **Ship all providers inside the core bundle.** Rejected
   for two reasons: (a) it inflates the core's dependency
   footprint (per ADR-0009 § "Worker safety"), and (b) it
   couples the bundle's release cadence to upstream APIs
   that change without notice (central-bank XML layout
   adjustments, Binance endpoint deprecations).
2. **Force hosts to write their own provider from scratch.**
   Rejected as a primary story because the contract surface
   needs at least three concrete consumers to be credible.
   The sub-package is the canonical reference; hosts MAY
   still write their own when they need it.
3. **Make the Symfony HttpClient a hard transitive dependency
   in the core.** Rejected per ADR-0009 § "Worker safety":
   adds a dependency every host pays for whether or not they
   need a real provider.
4. **Make the sub-package compatible with non-Symfony hosts.**
   Deferred. The contract is Symfony-tag-based, and the
   sub-package's HTTP transport is `symfony/http-client`.
   A future minor can add PSR-18 transport-pluggability;
   the v1.0.0 surface is Symfony-only.
5. **Ship a chain decorator in v1.0.0
   (`ChainRateProvider` that falls back across providers).**
   Deferred. The decorator pattern is proven by
   `CachedExchangeRateProvider`; chain semantics need a
   separate ADR with a priority + non-availability policy.
6. **Ship paid providers (Fixer, OpenExchangeRates,
   CurrencyLayer) in v1.0.0.** Deferred until API-key SPI
   is defined. The `CachedExchangeRateProvider` and
   `ExchangeRateProvidersBundle` from v1.0.0 already cover
   the structural shape a paid provider would slot into.

## Consequences

- The core's `composer.json` `require` block is unchanged;
  the `suggest` block gains one entry pointing to the new
  sub-package.
- The sub-package becomes the canonical pattern for
  "concrete HTTP integration" alongside the core's other
  integration-light sub-packages (Doctrine, Cycle, Forms,
  Serializer).
- The Symfony DI tag name (`finance_money.exchange_rate_provider`)
  is documented as a frozen contract surface; future
  providers MUST use this exact tag.
- The CI matrix grows a `provider-drift` workflow that
  produces informational issues on upstream schema drift.
- ADR-0012 v2 and ADR-0017 form a **paired split** for the
  bundle's data sub-packages: the catalogue (ADR-0012 v2)
  ships static data; the providers (ADR-0017) ship dynamic
  services. Future data sub-packages (e.g. holiday
  calendars, country/region metadata) follow the same
  pattern unless a future ADR argues for re-merging.

### What this ADR is NOT

- This ADR does not mandate the shipping of
  `elriseio/finance-exchange-rate-providers`. It defines the
  contract such a sub-package must satisfy if it ships.
  Physical shipping is a separate work item tracked in
  `Issues/open/developer/`.
- This ADR does not change the core's behaviour. The bundle
  works without the sub-package, with it, and with a
  host-built provider interchangeably.

## Follow-up

- implement the sub-package skeleton
  (`finance-exchange-rate-providers/` repo) and the first
  three providers (developer task, paired with this ADR's
  acceptance — see `ERP-001..ERP-009` in
  `finance-exchange-rate-providers/SPECS.md`);
- add the `suggest` entry to the core `composer.json`
  (developer task);
- ship `ExchangeRateProvidersBundle` with auto-tagging
  (developer task);
- ship the `FreshnessChecker` + `StaleRateException` and
  the `CachedExchangeRateProvider` decorator (developer task);
- add the `provider-drift` CI workflow (developer task);
- cross-link from
  `docs/components/exchange-rate-provider.md` (architect
  task);
- cross-link from `docs/ROADMAP.md` Wave 2 acceptance
  criteria (architect task);
- cross-link from
  `docs/PRODUCTION_READINESS_CHECKLIST.md` blocker #14
  to reflect that ADR-0017 pins the contract, not the
  physical sub-package shipping (architect task).

## Acceptance criteria

- `composer install` on the core with `--no-suggest` succeeds
  with no change in behaviour versus today;
- `composer require elriseio/finance-exchange-rate-providers`
  adds the sub-package without modifying the core's `require`
  block;
- every shipped provider carries the
  `finance_money.exchange_rate_provider` DI tag with a
  priority attribute, and is selected as the alias by
  `ExchangeRateProviderPass::process()` when enabled in
  `config/packages/`;
- `ExchangeRateProvidersBundle::loadExtension` registers the
  enabled providers with no host-side code change;
- a host can disable a provider via
  `finance_exchange_rate_providers.yaml` and the alias
  falls back to the next-priority tag (or to
  `InMemoryExchangeRateProvider` when no other is enabled);
- freshness policy contract holds: stale sample
  → `StaleRateException`; unreachable
  → `ProviderUnavailableException`; malformed
  → `MalformedResponseException`; unknown pair → `getRate()`
  returns `null`;
- the sub-package hot path never accepts a float parameter
  (PHPCS sniff, mirror of the core rule);
- the CI matrix has two lanes (with and without the
  sub-package); both lanes are green on the same `main`
  revision;
- on provider drift, the `provider-drift` workflow opens a
  GitHub issue within one run, assigns it to the package
  maintainer, and exits 1 (informational; not blocking);
- the bundle core has no `require` or `require-dev` entry
  for the sub-package or for any third-party exchange-rate
  provider SDK.
