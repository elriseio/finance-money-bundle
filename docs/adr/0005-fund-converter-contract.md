---
project_slug: finance-money-bundle
doc_slug: adr_0005_fund_converter_contract
doc_type: architecture_decision_record
applicable_roles: [architect]
version: 1
status: proposed
date: 2026-07-27
supersedes: null
related: [adr_0002, adr_0003, adr_0004, adr_0008]
tags: [core, conversion, external_integration, psp, exchange]
---

# ADR-0005: FundConverter Contract for External Representation Conversion

## Status

Proposed (target: accepted at end of Wave 2 in `docs/ROADMAP.md`).

## Context

`FundConverter` is the primary integration surface for PSPs, exchanges, and any other system that stores money as an integer with its own scaling (cents, satoshi, viims). Two industry precedents inform the contract:

- A long-running production conversion service exposes a full method set: float ↔ string ↔ int ↔ fund, plus an `externalMultiplier` parameter that bridges to PSP conventions (cents for fiat, satoshi for crypto, custom scales for virtual currency). This shape is the closest match to the bundle's needs and is the primary reference for `FundConverterInterface`.
- A more conservative open-source conversion library exposes a narrower surface: code lookup, exponent lookup, and major ↔ minor conversion. It does not implement `externalMultiplier` and silently relies on a code repository for old codes. This shape is lighter but does not cover PSP integration.

The bundle must support both flows without conflating them: (a) conversion between the canonical `Money` representation and per-currency minor units; (b) conversion between minor units and arbitrary external integer scales (PSP cents, satoshi, custom points).

## Decision

Define `FundConverterInterface` with explicit per-direction methods:

- `toCanonical(string|int $minor, Currency $currency): Decimal\Decimal` (returns the canonical decimal form of the per-currency minor value);
- `fromCanonical(Decimal\Decimal $amount, Currency $currency): int` (returns the integer minor value of the canonical decimal form, rounded using the converter's rounding policy);
- `toCanonicalFromExternal(string|int $external, Currency $currency, int $externalMultiplier): Decimal\Decimal`;
- `fromCanonicalToExternal(Decimal\Decimal $amount, Currency $currency, int $externalMultiplier): int`;
- `convertCanonical(Decimal\Decimal $amount, Currency $from, Currency $to, ExchangeRateProviderInterface $provider, ?DateTimeImmutable $at = null): Decimal\Decimal` (high-level helper for cross-currency conversion through the canonical decimal form).

A default `FundConverter` implementation:

- uses BCMath for `toCanonicalFromExternal` and `fromCanonicalToExternal`;
- rounds `fromCanonical` with the default HALF-UP policy;
- fails on negative `externalMultiplier`, `externalMultiplier === 0`, or any value that would overflow the configured int range;
- provides structured exception types (`InvalidExternalMultiplierException`, `FundConversionOverflowException`).

External integration is not optional. `toCanonical` and `fromCanonical` are first-class APIs of the bundle, not adapt-only methods. This matches long-running production usage and avoids host applications reinventing the wheel.

## Alternatives

1. Bake `externalMultiplier` into `Currency` itself. Rejected: a single currency can have many external scales (Stripe cents, Binance satoshi), and binding them to one currency breaks the model.
2. Use reflection over the type to detect PSP integration. Rejected: implicit, not testable, not type-safe.
3. Move conversion to ad-hoc helper classes. Rejected: drifts back to the four-implementations pattern the bundle is meant to eliminate.

## Consequences

- Host applications standardize on `FundConverter` for PSP integration.
- `convertCanonical` requires an explicit `ExchangeRateProviderInterface`; a future ADR fixes the provider contract.
- Overflow, invalid multiplier, and rounding conflicts are detected at conversion time, not silently propagated.
- Conversion metrics can be observed through a `Metering` decorator (cross-cutting observability track, see `docs/ROADMAP.md`).

## Follow-up

- implement `src/FundConverter.php` (developer task, Wave 2);
- add contract tests for round-trip conversion across the default catalogue;
- add a property-based test asserting `toCanonical(external) → fromCanonical → toCanonical(external) == original` for 1000 random pairs;
- record benchmark target: `> 500k conversions/sec` for `toCanonical`/`fromCanonical` paths.

## Acceptance criteria

- the interface has no float-typed parameters or return values;
- invalid `externalMultiplier` fails before any BCMath call;
- overflow detection is precise (no silent truncation to PHP_INT_MAX);
- the contract is symmetric: `toCanonical(fromCanonical(x)) == x` (modulo rounding policy) for valid inputs.
