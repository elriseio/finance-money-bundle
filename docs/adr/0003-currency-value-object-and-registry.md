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
- A widely deployed open-source conversion library: repository-driven `getByCode` / `getByOldCode` lookups, with a decorator surface for converting between major and minor via `exponent`-based scaling.

The bundle must:

- keep currency metadata immutable and side-effect free;
- support fiat, crypto, and custom currencies with a uniform contract;
- support additivity (custom currencies registered by host applications) without breaking internal lookups;
- be hot-path-safe: the registry must answer `has`/`get`/`tryGet` without reloading metadata, allocating arrays, or calling the database.

## Decision

Define a `Currency` final readonly value object with the following public contract:

- `code(): string` (uppercase ISO-4217 alpha-3 or canonical custom code);
- `numericCode(): ?string` (ISO-4217 numeric, nullable for crypto and custom);
- `scale(): int` (non-negative, fits in a `int8` for the public catalogue);
- `type(): CurrencyType` (`Fiat`, `Crypto`, `Custom`);
- `isSameCurrency(Currency $other): bool` (identity by `code()` only).

The value object additionally carries **consumer-supplied metadata** that is exposed on the concrete class but **not** on the public `CurrencyInterface`:

- `symbol(): string` (display symbol, defaults to `code` when absent);
- `name(): string` (English name, defaults to `code` when absent).

The `symbol` and `name` fields are **implementation metadata, not contract**: consumers store and retrieve them through the concrete `Currency` class (or via `(Currency) $interface_instance` cast). They are **never used by the bundle core** for arithmetic, conversion, formatting, or any other runtime operation. The bundle does **not** ship canonical symbols in any catalogue, registry, JSON resource, or default. Hosts register their own symbols at the UI edge (typically via Symfony Intl or a per-locale lookup); the bundle's `Money::beautify(string $value, int $precision, string $symbol): string` accepts the symbol as a parameter and inserts it verbatim.

Define `CurrencyRegistryInterface` with:

- `has(string $code): bool`;
- `get(string $code): Currency` (throws `UnknownCurrencyException`);
- `tryGet(string $code): ?Currency`;
- `all(): array<string, Currency>` (returns a defensive copy);
- `byType(CurrencyType $type): array<string, Currency>`;
- `register(Currency $currency): void` (immutable replacement; the registry freezes prior state for already-issued snapshots).

The bundle ships no default currency registry. Host applications populate the registry at boot time via `CurrencyRegistry::mutable()->register(...)` (or `CurrencyRegistry::fromCatalogue(...)` for an immutable seed). The registry is generic in-memory storage; the bundle does not own currency data.

The v1 baseline does **not** ship any catalogue artefact. Earlier versions of this ADR specified a four-code curated catalogue (BTC / ETH / USDT / XOF) as a test scaffold, but the operator's 2026-07-27 directive explicitly rejected default catalogues in any form (production, test, or fixture). Currency coverage is exercised by the integration scenarios' inline multi-currency seed (`itests/scenarios/*.php` build their own `CurrencyRegistry::fromCatalogue(...)` from inline arrays covering BTC, ETH, USDT, USD, EUR, GBP, JPY, XOF) and by the unit tests' `Currency::crypto(...)` / `Currency::iso(...)` factory calls. The bundle is configuration-agnostic at the registry level.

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
