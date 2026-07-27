# ADR-0001: Establish the Core Monetary Boundary

- Status: accepted
- Date: 2026-07-27
- Authors: architect

## Context

The repository is empty of implementation code but targets reusable monetary behavior for PHP and Symfony applications. Monetary operations need a stable boundary before framework adapters, persistence integrations, or exchange-rate implementations are added.

## Decision

Establish an immutable `Money` value object as the primary domain boundary. Store and calculate decimal amounts without binary floating-point arithmetic. Require currency metadata for every value and reject mixed-currency arithmetic unless conversion is explicit. Keep integrations outside the core and expose them through interfaces.

## Alternatives

1. Use primitive integers or decimal strings throughout application code. Rejected because currency semantics and invariants remain implicit.
2. Couple the core directly to Doctrine or Symfony Forms. Rejected because infrastructure would constrain reuse and testing.
3. Permit implicit currency conversion during arithmetic. Rejected because it hides rate and rounding decisions.

## Consequences

- Core behavior can be tested independently from Symfony and storage.
- Callers must make conversion and rounding policies explicit.
- Adapter packages and application configuration carry additional integration work.
- Public arithmetic and serialization behavior must be treated as compatibility contracts.

## Follow-up

- define the concrete PHP interfaces;
- implement decimal arithmetic and contract tests;
- define the currency registry update policy;
- decide exchange-rate freshness and persistence boundaries in separate ADRs.
