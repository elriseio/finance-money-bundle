# MoneyConverter Component

## Purpose

Thin conversion service that wraps an
[`ExchangeRateProviderInterface`](../architecture/contracts/exchange-rate-port.md),
a [`CurrencyRegistryInterface`](../architecture/contracts/currency-registry.md),
and an optional clock into a single fluent entry point. The
service exists so call sites that reuse the same provider across
a request, session, or handler do not have to thread the
provider through every `Money::convert()` invocation.

The service does NOT alter `Money`'s contract or hide the
conversion cost — `MoneyConverter` makes the conversion explicit
at the call site and `Money` stays a pure value object. Caching,
multi-source aggregation, and freshness checks are provider
concerns (per `ExchangeRateProviderInterface` docblock); the
service MUST NOT introduce its own cache.

## Inputs

- an `ExchangeRateProviderInterface` (mandatory; the rate source);
- a `CurrencyRegistryInterface` (mandatory; resolves three-letter
  ISO codes into `Currency` value objects);
- an optional `\DateTimeImmutable` clock injection (defaults to
  `new DateTimeImmutable()` on each call when omitted).

## Outputs

- `convert(Money $money, Currency|string $target, ?DateTimeImmutable $at = null): Money` — the converted `Money`;
- `rate(Currency $from, Currency|string $to, ?DateTimeImmutable $at = null): Decimal` — the provider's multiplicative rate;
- `with(ExchangeRateProviderInterface $provider): self` — an immutable override for tests and ad-hoc scoping.

## Invariants

- the service is `final readonly` and holds no mutable state;
- `convert()` propagates `Money::convert()`'s exceptions
  unchanged (`CurrencyMismatchException` on same-currency
  conversion, `ExchangeRateUnavailableException` when the
  provider returns `null`);
- `rate()` throws `ExchangeRateUnavailableException` with the
  same payload shape (`from`, `to`, `as_of`, `source`) that
  `Money::convert()` uses, so callers can switch between the
  two entry points uniformly;
- `with()` returns a new instance; the registry and clock carry
  over unchanged.

## Failure Modes

| Condition | Expected behavior |
|---|---|
| target code unknown to the registry | raise `UnknownCurrencyException` via the registry |
| provider returns `null` for the requested pair | raise `ExchangeRateUnavailableException` |
| source and target currencies are identical | raise `CurrencyMismatchException` (propagated from `Money::convert`) |

## Dependencies

`MoneyConverter` depends on `ExchangeRateProviderInterface`,
`CurrencyRegistryInterface`, `Money`, `Currency`, `Decimal`,
`ExchangeRateUnavailableException`. It MUST NOT depend on
Doctrine, HTTP clients, cache adapters, Symfony autowiring, or
any UI layer. The Symfony Bundle extension (DE-017) wires the
service into the container; the service itself is framework-free.

## Verification

Unit tests cover: happy-path single conversion, target string
resolution through the registry, `with()` override, propagation
of `ExchangeRateUnavailableException`, propagation of
`CurrencyMismatchException` when source equals target, and the
optional clock injection.

Contract tests (`tests/Contract/MoneyConverterContractTest.php`)
are deferred: the service is a concrete class so the interface
contract is exercised by the unit suite directly.
