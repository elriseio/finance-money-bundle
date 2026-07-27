# Finance Money Bundle Architecture

## Purpose

The Finance Money Bundle is a production-grade Symfony Bundle for high-load financial applications. It provides type-safe monetary values for PHP and Symfony applications while isolating decimal arithmetic, currency semantics, representation conversion, exchange-rate integration, framework adapters, and operational safeguards behind explicit contracts.

## Scope

The core package owns:

- immutable `Money` and `Currency` value objects;
- decimal arithmetic backed by BCMath;
- currency metadata and registry lookup;
- conversion between domain, storage, API, and external integer representations;
- exchange-rate provider contracts;
- Symfony Bundle registration, configuration validation, and service wiring;
- production safeguards such as bounded resource usage, deterministic behavior, structured failure reporting, and benchmark-tested hot paths.

Optional integrations may provide Forms, Serializer, Doctrine, cache, transport, and observability adapters without expanding the core domain model.

## Non-goals

The bundle does not own ledgers, journal entries, account balances, payment orchestration, settlement, tax calculation, fee policy, exchange-rate sourcing policy, or persistence schemas.

## Architectural Principles

1. Money arithmetic never relies on binary floating-point values.
2. Money values are immutable and always carry currency metadata.
3. Arithmetic between different currencies is rejected unless an explicit conversion is requested.
4. Domain contracts remain independent from Doctrine, HTTP clients, cache implementations, and Symfony Forms.
5. Exchange-rate retrieval is replaceable through a provider interface.
6. Cache is an optimization and must not become the authoritative rate source.
7. Rounding and scale are explicit, deterministic, and tested at contract boundaries.
9. Symfony integration is first-class, but the monetary domain remains framework-portable.
10. Hot paths avoid network, database, filesystem, and service-container work after initialization.
11. Shared registries and immutable configuration are safe for long-lived workers and concurrent requests.
12. Performance claims require reproducible benchmarks and defined workload limits.

## High-Load Readiness

High-load readiness is a release requirement, not an optional optimization. The bundle must provide:

- zero network or database calls in core arithmetic;
- immutable, eagerly validated configuration at container compilation time;
- efficient currency lookup with no repeated catalog construction per request;
- cache decorators that are bounded, observable, and safe to bypass;
- deterministic behavior in PHP-FPM, worker, and long-running process models;
- no unbounded collections, retries, recursion, or memory growth in public APIs;
- benchmarks for arithmetic, registry lookup, conversion, and rate-cache paths;
- load and failure tests for concurrent cache misses, provider latency, and degraded dependencies.

Target latency and throughput budgets must be defined from representative workloads before the first production release. The bundle must not claim high-load readiness based only on unit-test success.


```text
Application
    -> Money value objects and conversion contracts
        -> Currency registry
        -> Decimal arithmetic
        -> Exchange-rate provider port
            -> HTTP, database, cache, or application adapters
        -> Optional Symfony adapters
```

## Data Flow

1. An application creates a `Money` value from a validated decimal and currency code.
2. `CurrencyRegistry` resolves scale, type, and display metadata.
3. Arithmetic delegates to decimal operations and preserves the currency invariant.
4. Conversion requests an explicit exchange-rate provider and records the requested valuation time where applicable.
5. External adapters translate to storage, transport, or UI formats at the boundary.

## Failure Boundaries

- Invalid amounts fail during value-object construction.
- Unknown currencies fail through strict lookup or return null through an explicitly soft lookup.
- Currency mismatch fails before arithmetic.
- Unsupported scale or precision fails before a result is returned.
- Missing exchange rates fail through a domain-level exception.
- Cache failures degrade to the configured underlying provider when possible.

## Current Repository State

The repository is at documentation and package-bootstrap stage. No application source tree has been established yet. The documents in this directory define the initial architecture and acceptance boundaries for implementation.

## Evolution Rules

Any new public component, persistence adapter, or cross-package contract requires an ADR and an update to the component and contract indexes. Changes to arithmetic, scale, rounding, or serialization require compatibility examples and contract tests.
