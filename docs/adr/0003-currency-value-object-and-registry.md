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
