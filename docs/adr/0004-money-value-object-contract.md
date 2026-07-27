---
project_slug: finance-money-bundle
doc_slug: adr_0004_money_value_object_contract
doc_type: architecture_decision_record
applicable_roles: [architect]
version: 1
status: proposed
date: 2026-07-27
supersedes: null
related: [adr_0001, adr_0002, adr_0003, adr_0005, adr_0006, adr_0008]
tags: [core, value_object, contract, performance, high_load, allocation]
---

# ADR-0004: Money Value Object and Public Contract

## Status

Proposed (target: accepted at end of Wave 1 in `docs/ROADMAP.md`).

## Context

Three production precedents inform the contract:

- `<vendor>/legacy-money` (`<vendor>/legacy-money/src/Money.php`) is a thin DTO: `getId()`, `getAmountObject()` returning a `PreciseNumber`, and `jsonSerialize`. The class is not immutable, has no arithmetic, and `getId()` is a misleadingly named currency-code accessor.
- `Eco\Framework\Finance\PreciseNumber` (same package) uses `int $amount + int $exponent` and relies on `sprintf`/`number_format` for formatting; mutation through `changeExponent()` is public.
- The reference `Money` shape from a long-running production deploy provides `plus`, `minus`, `multipliedBy`, `dividedBy`, `negated`, `abs`, `isZero`, `isPositive`, `isNegative`, `compare`, `allocate`, `format`, `toFloat`, `__toString`, and explicit currency mismatch rejection.

The bundle must freeze the public surface so high-load consumers can rely on allocation-free arithmetic and predictable identity. A public mutable class is not acceptable.

## Decision

Define `Money` as a `final readonly` class with the following contract:

- constructor: `public function __construct(Decimal\Decimal $amount, Currency $currency)`. No alternative constructors; static named constructors live on the value object itself.
- static named constructors: `of(string|int $amount, Currency|string $currency)`, `zero(Currency $currency)`, `fromMinor(int $minorUnits, Currency $currency)`, `fromCanonicalString(string $value, Currency $currency)`, `tryFromAny(mixed $input, Currency $currency): ?self`.
- arithmetic (all return a new instance, never mutate): `plus`, `minus`, `multipliedBy`, `dividedBy`, `mod`, `negated`, `abs`.
- comparison: `compare(?ExchangeRateProviderInterface $provider = null): int` accepts an optional provider to enable cross-currency comparison via `$other->convert($this->currency, $provider)`; without a provider the cross-currency path raises `CurrencyMismatchException`; `isZero`, `isPositive`, `isNegative`, `equals`.
- allocation: `allocate(int $parts): array<int, Money>` with deterministic distribution of the residual minor units.
- conversion: `convert(Currency $target, ExchangeRateProviderInterface $provider, ?DateTimeImmutable $at = null): Money`; raises `CurrencyMismatchException` only when called with the same currency, `ExchangeRateUnavailableException` when the provider cannot produce a rate.
- inspection (no allocation in the hot path): `amount(): Decimal\Decimal`, `currency(): Currency`, `minorUnits(): int`, `canonicalString(): string`.
- display only (returns a defensive copy, never mutates state): `format(?string $locale = null): string`.
- serialization: `jsonSerialize(): array` returning `{'amount': string, 'currency': string}`; deserialization goes through a `SerializerInterface` implementation (separate sub-package).
- failure modes raise domain exceptions: `CurrencyMismatchException`, `MathScaleException`, `UnknownCurrencyException`, `ExchangeRateUnavailableException`, `InvalidAmountException`.

Currency mismatch is rejected in the constructor of derived operations. `Money::of(..., 'USD')->plus(Money::of(..., 'EUR'))` is a static-level error, not a runtime ambiguity. The contract is enforced by a static analysis rule.

## Alternatives

1. Expose `setAmount`/`setCurrency` mutators. Rejected: violates immutability and auditability.
2. Use a fluent setter pattern with `withAmount`. Rejected: encourages currency switches on an existing instance, which is exactly the implicit-mix the bundle forbids.
3. Use `__call` proxying. Rejected: defeats static analysis and IDE autocompletion.

## Consequences

- All arithmetic produces a new object; per-request allocation is bounded by the rate of operations, not by accidental mutation.
- `convert` is the only way to combine different currencies, and it always requires an explicit provider and timestamp.
- The class is safe for shared use across long-running workers because its instances are immutable and reference-equal when their `decimal` and `currency` are equal.
- The contract serves as the input/output shape for adapters (Forms, Serializer, Doctrine) without coupling the core to those packages.

## Follow-up

- implement `src/Money.php` (developer task, Wave 1);
- add a contract test that asserts allocation distribution, currency mismatch, division by zero, and conversion semantics;
- add a static rule (`tests/Rules/MoneyIsFinalReadonlyTest.php`) preventing future regressions of the immutability invariant;
- record benchmark targets: `> 1M allocations/sec` for the no-op path (constructor of pre-validated value), `> 200k ops/sec` for `plus`/`minus`, `> 50k ops/sec` for `allocate(1000)`.

## Acceptance criteria

- the class is `final` and `readonly`;
- currency mismatch raises an exception with `code_from`/`code_to` in context;
- `allocate(2)` on a money value with a 1-unit residual returns `[..., 1, 0]` or `[..., 0, 1]` deterministically based on the requested distribution rule;
- the public API surface is stable across `1.x`;
- contract tests pass under PHP 8.2 / 8.3 / 8.4.
