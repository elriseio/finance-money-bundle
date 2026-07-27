# Runbook

## Purpose

This runbook describes the first response to correctness, integration, and release problems in the Finance Money Bundle.

## First 30 Minutes

1. Identify the package version, PHP version, BCMath availability, and affected integration.
2. Capture the failing input shape without recording customer identifiers or sensitive financial data.
3. Determine whether the failure is arithmetic, currency metadata, exchange-rate retrieval, serialization, or framework wiring.
4. Reproduce with the smallest deterministic test case.
5. Check whether the behavior is covered by a public contract test.
6. Stop releases that can change monetary results until the failure mode is classified.

## Failure Triage

### Arithmetic or Rounding Difference

- compare decimal strings, scale, and rounding mode;
- verify that no caller converted through float before entering the bundle;
- add a regression test using boundary values and negative values;
- treat a changed result as a compatibility event requiring review.

### Currency Lookup Failure

- verify the code, scale, and currency type in the configured registry;
- distinguish unknown currency from deliberately unsupported currency;
- add or correct registry configuration rather than adding implicit fallback.

### Exchange Rate Unavailable

- verify provider availability and requested currency pair;
- use a previously approved fallback only if the application contract permits it;
- never substitute a guessed or stale rate silently;
- record the provider failure and requested valuation time.

### Cache Failure

- confirm that the underlying provider remains available;
- bypass cache when the adapter contract allows graceful degradation;
- inspect latency and error rate before restoring cache reliance;
- do not treat cache contents as authoritative.

### Framework Integration Failure

- isolate the core value-object behavior from the adapter;
- verify service configuration and package version compatibility;
- reproduce with a minimal Symfony test container;
- keep framework-specific fixes outside the core package.

### High-Load Regression

- compare p95 and p99 latency, throughput, allocation rate, and memory usage against the release budget;
- identify whether the regression is in arithmetic, registry access, serialization, cache contention, provider latency, or container wiring;
- reproduce with the same worker model and concurrency profile as the affected deployment;
- check for per-request catalog construction, hidden I/O, unbounded retries, and long-lived worker state;
- block release until the regression has a bounded mitigation and a repeatable test or benchmark.


A release must not proceed when any of the following is unresolved:

- a public arithmetic or rounding contract changed without an ADR;
- a currency mismatch can produce a result instead of failing;
- a conversion is silently lossy;
- a test failure is being ignored in a monetary path;
- a dependency or adapter introduces a core-to-infrastructure coupling;
- high-load latency, throughput, memory, or degraded-dependency budgets are missing or failing;
- Symfony container compilation or supported-version integration checks fail.

## Escalation

Escalate cross-package contract changes to the architect. Route implementation work to the developer with a bounded acceptance list and a reference to the affected document in `docs/`.
