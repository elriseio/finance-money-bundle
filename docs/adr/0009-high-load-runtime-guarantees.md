---
project_slug: finance-money-bundle
doc_slug: adr_0009_high_load_runtime_guarantees
doc_type: architecture_decision_record
applicable_roles: [architect]
version: 1
status: proposed
date: 2026-07-27
supersedes: null
related: [adr_0002, adr_0003, adr_0004, adr_0005, adr_0006, adr_0007, adr_0010]
tags: [high_load, performance, worker_safety, observability, release_gate, failure_modes]
---

# ADR-0009: High-Load Runtime Guarantees and Release Gates

## Status

Proposed (target: accepted at end of Wave 6 in `docs/ROADMAP.md`).

## Context

The bundle must be production-grade for high-load financial applications. "Production-grade" means:

- p95 and p99 latency budgets for the hot path are defined and tested;
- memory growth in long-running workers is bounded;
- hidden I/O, unbounded collections, and unbounded retries are forbidden on the hot path;
- observability is built in, not bolted on;
- regression tests fail the build before production ever sees the change.

The reference archive shows that production deployments use long-running workers and async consumers (RoadRunner, Swoole, FrankenPHP, Symfony Messenger). A regression in the hot path would silently accumulate.

## Decision

Adopt a four-track guarantee for the bundle:

### 1. Hot-path purity

- no I/O (network, filesystem, database) is performed by `Money`, `Currency`, `Decimal`, or `FundConverter`;
- no per-request service-container lookups in the hot path after container compile;
- no reflection or `class_exists` calls in the hot path;
- all configuration is loaded once at container compile time.

### 2. Worker safety

- long-running workers (RoadRunner, Swoole, FrankenPHP) must be safe to use the bundle indefinitely;
- caches are bounded with explicit maximum size and explicit eviction policy;
- no global state escapes a request except through the container-managed singletons;
- per-request state lives in a `RequestContext` value object passed by reference when needed.

### 3. Observability

- the bundle ships a `Money\Observability\Metrics` interface with `Counter`, `Histogram`, and `Gauge` ports;
- default no-op implementations exist for environments without metrics;
- PSR-3 logger channel `money` is reserved;
- domain events for cache hits/misses, rate refreshes, and conversion overflows are emitted on a callable sink.

### 4. Release gates

- p95 latency on `Money::of(...)` plus `Money::plus` < `0.5ms` per op on a 4-vCPU reference machine;
- p99 latency on the same path < `2ms`;
- memory growth per 1M operations < `1MB` steady state (no leak);
- load test for a 30-minute run with 1k RPS must show flat heap and steady p99;
- a degraded-dependency test simulates cache outage, network timeout, and provider 5xx; the bundle must fail explicitly and never silently substitute a guessed value;
- a failure-injection test simulates a rate older than 24h; the bundle must raise `StaleExchangeRateException` (or a configured policy).

The release gate is wired into `make pre-prompt-publish` and CI. A green `make test` is not enough; the bundle must pass `make bench`, `make load`, and `make chaos` to declare high-load readiness.

## Alternatives

1. Defer performance work until after the public API stabilises. Rejected: an API frozen without benchmarks becomes a permanent performance debt.
2. Use a third-party APM as the only gate. Rejected: APM is post-hoc; the bundle must be self-validating.
3. Provide a "high-load mode" flag the host application can toggle. Rejected: the bundle must be high-load by default; degrading should be opt-out, not opt-in.

## Consequences

- The bundle ships a `bench/` directory with reproducible benchmark scripts;
- a `docs/operations/high-load.md` runbook defines the operational expectations;
- a public dashboard reports benchmark results across the supported matrix;
- a regression that breaks the gate is a release blocker.

## Follow-up

- implement the metrics interface and the no-op default (developer task, Wave 4);
- build a `bench/MoneyBench.php` harness and a `bench/ExchangeRateBench.php` harness (developer task, Wave 4);
- add a `make bench` and a `make load` target that runs the harnesses in CI (developer task, Wave 4);
- add a `make chaos` target that injects failure modes and asserts the expected error policy (developer task, Wave 6);
- publish benchmark results in `docs/operations/high-load.md` after each release.

## Acceptance criteria

- the bundle declares a high-load readiness flag in its README only after the gate is green;
- CI fails when p99 latency regresses by more than 20% versus the baseline;
- the failure-injection suite is run on every release candidate.
