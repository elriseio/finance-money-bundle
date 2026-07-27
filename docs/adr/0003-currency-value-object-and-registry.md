---
project_slug: finance-money-bundle
doc_slug: adr_0003_currency_value_object_and_registry
doc_type: architecture_decision_record
applicable_roles: [architect]
version: 1
status: proposed
date: 2026-07-27
supersedes: null
related: [adr_0001, adr_0002, adr_0005, adr_0009]
tags: [core, currency, registry, performance, high_load]
---

# ADR-0003: Currency Value Object and Registry Contract

## Status

Proposed (target: accepted at end of Wave 1 in `docs/ROADMAP.md`).

## Context

The reference archive shows three production-grade patterns for currency metadata:

- `<vendor>/currency-enum` (production-validated reference): hard-coded enum with 300+ entries, including ISO-4217, crypto, and chain-specific variants (for example, stable tokens on multiple networks and BEP-20 / TRC-20 variants).
- `<vendor>/currency-dto` (`<vendor>/currency-dto/src/Currency.php`): plain mutable DTO with `id`, `alpha3`, `number3`, `exponent`; multi-source rate parser aggregates CBR-style, ECB-style, NBG-style, NBS-style, and crypto-CCL parsers behind one facade.
- `<vendor>/yii-currency-converter` (`<vendor>/yii-currency-converter/src/components/CurrencyConverter.php`): repository-driven `CurrencyRepository::getByCode/getByOldCode`, decorator surface for converting between major and minor with `exponent`-based scaling.

The bundle must:

- keep currency metadata immutable and side-effect free;
- support fiat, crypto, and custom currencies with a uniform contract;
- support additivity (custom currencies registered by host applications) without breaking internal lookups;
- be hot-path-safe: the registry must answer `has`/`get`/`tryGet` without reloading metadata, allocating arrays, or calling the database.

## Decision

Define a `Currency` final readonly value object with at minimum:

- `code(): string` (uppercase ISO-4217 alpha-3 or canonical custom code);
- `numericCode(): ?string` (ISO-4217 numeric, nullable for crypto and custom);
- `scale(): int` (non-negative, fits in a `int8` for the public catalogue);
- `type(): CurrencyType` (`Fiat`, `Crypto`, `Custom`);
- `symbol(): string` (preferred display symbol, defaults to `code` when absent);
- `name(): string` (English name, defaults to `code` when absent);
- `isSameCurrency(Currency $other): bool` (identity by `code()` only).

Define `CurrencyRegistryInterface` with:

- `has(string $code): bool`;
- `get(string $code): Currency` (throws `UnknownCurrencyException`);
- `tryGet(string $code): ?Currency`;
- `all(): array<string, Currency>` (returns a defensive copy);
- `byType(CurrencyType $type): array<string, Currency>`;
- `register(Currency $currency): void` (immutable replacement; the registry freezes prior state for already-issued snapshots).

The default registry ships a curated catalogue generated at build time and validated against an offline JSON Schema. The bundle parses the JSON exactly once at container compile time and exposes the registry as an immutable singleton service. Lookups are O(1) hash map reads.

The catalogue is versioned (`catalogue_version`) and exposed for diagnostics; a missing version match is a hard error in the container compile pass.

### Curated catalogue v1 scope (locked 2026-07-27 by operator)

The curated catalogue ships with **exactly four (4) codes** covering
the range of `scale` the host application is reasonably expected
to encounter, from Bitcoin's smallest unit down to small fiat-like
display scales. The point is **not** to be a global registry; the
point is to verify that the bundle's scale, rounding, and
currency-type machinery work across the full production scale
range without rounding or precision failures.

```
BTC  scale=8   type=Crypto    (top of the range; satoshi-level arithmetic)
ETH  scale=18  type=Crypto    (mid-range; wei-level arithmetic)
USDT scale=6   type=Crypto    (low-mid; stablecoin, decimal precision)
XOF  scale=0   type=Fiat      (bottom; zero-decimal fiat, rounding edge case)
```

Rationale:

- `BTC` and `ETH` together exercise the high-precision end of the
  crypto scale range (8 and 18 decimals) and the two common
  external multipliers via `FundConverter` (`100000000` for BTC
  satoshi, `10^18` for ETH wei).
- `USDT` exercises the stablecoin mid-range (6 decimals) and the
  single-network vs multi-network symmetry without pre-loading
  the chain-specific catalogue subset (`USDTT`, `USDTE`,
  `BNBBSC`, etc., are out of v1 scope).
- `XOF` (West African CFA franc) exercises the zero-decimal fiat
  edge — important because `quantize(0, ...)` is a frequent
  rounding-test branch and `JPY` is not the only zero-decimal
  fiat in ISO-4217.
- The bundle does **not** ship more codes than these four. Host
  applications register their own currencies through
  `CurrencyRegistry::mutable()->register(...)` when they need
  more. DE-003 builds the catalogue from this four-code
  baseline; Wave 5 (DE-026..DE-030, ADR-0008) does not extend
  the core catalogue from a sub-package, only from
  application-level configuration.
- A future ADR may add `USD`, `EUR`, `RUB`, `KZT`, etc. as a
  separate task when a real host application needs them. Adding
  codes is a data change, not an architectural change; the v1
  baseline is intentionally minimal so that the
  "what does v1 contain?" question has a sharp answer.

## Alternatives

1. Use Doctrine or a DB-backed catalogue. Rejected for the hot path; the catalogue is configuration, not application data. Optional adapter packages may provide DB-backed extensions.
2. Use PSR-3 logger calls during catalogue construction. Rejected: silent success is required; missing currencies fail loudly but a logger call on every `register` would defeat the hot path.
3. Store metadata in APCu. Rejected: lifecycle is unclear in long-running workers; compile-time generation is the canonical source.

## Consequences

- The core can answer any currency lookup in O(1) without I/O.
- Adding a new currency becomes a single-line configuration change; the build step recomputes the catalogue hash and refuses to boot if it diverges from a declared lock.
- Custom currencies from the host application do not pollute the built-in catalogue.
- Diagnostics can introspect the catalogue version, count by type, and the full list for audit purposes.

## Follow-up

- ship a JSON catalogue with the bundle and validate it on `composer install` via a `composer.json` `scripts` entry (developer task, Wave 1);
- add a registry snapshot class to support parallel workers without global state;
- add a contract test covering `has`, `get`, `tryGet`, `byType`, immutability after `register`, and frozen snapshot semantics.

## Acceptance criteria

- registry construction is allocation-free after container compile;
- lookups return the same instance for the same code within one process (immutable caching);
- `tryGet` never throws;
- `get` raises `UnknownCurrencyException` with `code` and `catalogue_version` in the exception context;
- the registry is safe for use in long-running worker models (RoadRunner, Swoole, FrankenPHP).
