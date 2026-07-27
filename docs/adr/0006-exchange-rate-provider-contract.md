---
project_slug: finance-money-bundle
doc_slug: adr_0006_exchange_rate_provider_contract
doc_type: architecture_decision_record
applicable_roles: [architect]
version: 1
status: proposed
date: 2026-07-27
supersedes: null
related: [adr_0001, adr_0002, adr_0004, adr_0005, adr_0007]
tags: [core, exchange_rate, port, adapter, performance, high_load, failure]
---

# ADR-0006: Exchange Rate Provider Port and Decorator Strategy

## Status

Proposed (target: accepted at end of Wave 2 in `docs/ROADMAP.md`).

## Context

Two precedents are relevant:

- `<vendor>/legacy-exchange-rate` aggregates multiple parsers (central-bank XML/JSON, ECB, NBG, NBS, crypto aggregator) per source, persists results, and exposes import/parse as a batch operation. The model assumes a scheduled batch update.
- The reference implementation wraps the same idea in a Redis-cached EUR-pair decorator with a 3-hour TTL and a graceful degradation path (Redis down → DB).

The bundle must:

- separate the source of truth (provider port) from caching, from fallbacks, from observability;
- keep the hot path free of network I/O when the cache hits;
- support scheduled, on-demand, and ad-hoc providers in the same process without coupling to a specific transport;
- make rate freshness explicit (a rate is not just a number; it has a `DateTimeImmutable` and a `source`).

## Decision

Define `ExchangeRateProviderInterface`:

```php
interface ExchangeRateProviderInterface
{
    public function rate(Currency $from, Currency $to, ?DateTimeImmutable $at = null): ExchangeRate;
}
```

`ExchangeRate` is a `final readonly` value object with:

- `from(): Currency`;
- `to(): Currency`;
- `value(): Decimal\Decimal` (canonical decimal string form);
- `asOf(): DateTimeImmutable`;
- `source(): string` (provider identifier, e.g. `cbr`, `ecb`, `binance`, `db`);
- `staleness(): ?int` (seconds since `asOf`, null when not applicable).

Define decorators as separate classes in the core:

- `CachedExchangeRateProvider`: PSR-6 / PSR-16 cache, configurable TTL, EUR-pair strategy, structured cache key (`{provider}:{asOf()->format('Y-m-d')}:{from}->{to}`);
- `ObservingExchangeRateProvider`: emits domain events for hits/misses/refreshes (PSR-14 if installed, else a thin callable sink);
- `MultiSourceExchangeRateProvider`: tries providers in order, with `preferFresh` and `preferFast` policies and a `requireSources: array<string>` filter;
- `DegradedExchangeRateProvider`: optional fallback to a snapshot stored on disk when all live providers fail (operator opt-in, never default).

A `NullExchangeRateProvider` is provided for test and offline use only. It is not a default. Production wiring requires at least one real provider and the cache decorator.

## Alternatives

1. Make caching implicit inside every provider. Rejected: makes providers coupled to a specific cache backend and prevents explicit observability.
2. Use a single in-process array for caching. Rejected: in long-running workers the array grows unbounded; the bundle must bound memory.
3. Force callers to call `Money::convert` with a provider per call. Rejected: the provider is application infrastructure and should be wired once in the container.

## Consequences

- The hot path is `CachedExchangeRateProvider` only: O(1) hash read for cache hit, network only on miss.
- The provider chain is composable: production wires `CachedExchangeRateProvider(MultiSourceExchangeRateProvider([HttpProvider, DbProvider]))`.
- Failure modes are explicit: `ExchangeRateUnavailableException` (rate missing), `StaleExchangeRateException` (rate older than configured threshold), `UnsupportedCurrencyPairException` (provider does not cover the pair).
- The decorators are independently testable: each contract test uses a `InMemoryExchangeRateProvider` as a baseline and a stubbed cache.

## Follow-up

- implement provider port, value object, and decorators (developer task, Wave 2);
- ship a `BoundedCache` policy that evicts on size or TTL with a hard upper bound (default 50k entries, configurable);
- add a contract test for cache hit, miss, expiry, eviction, fallback, and stale-rate detection;
- record benchmark target: cache hit `> 1M ops/sec`, cache miss dominated by the inner provider, full chain p99 `< 5ms` in dev profile with a stub provider.

## Acceptance criteria

- the contract is exception-driven, never returns `null` or `0`;
- a missing rate is distinguished from a stale rate;
- the cache decorator supports both PSR-6 and PSR-16 through a thin `CacheAdapter` port;
- the provider chain can be reconfigured at runtime through a `TaggedIteratorInterface` argument.
