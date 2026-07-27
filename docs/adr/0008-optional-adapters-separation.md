---
project_slug: finance-money-bundle
doc_slug: adr_0008_optional_adapters_separation
doc_type: architecture_decision_record
applicable_roles: [architect]
version: 1
status: proposed
date: 2026-07-27
supersedes: null
related: [adr_0004, adr_0007, adr_0009]
tags: [adapters, dependency_footprint, separation, performance, optional]
---

# ADR-0008: Optional Adapters as Separate Sub-Packages

## Status

Proposed (target: accepted at end of Wave 5 in `docs/ROADMAP.md`).

## Context

The bundle must remain usable in environments that have no Doctrine, no Twig, no Symfony Forms, no Symfony Serializer. Several precedents inform the separation:

- A long-running production converter includes a `mappingAmountCurrencies` helper for DTO bulk conversion (amount + currency pairs). A generic serializer should not force this surface on the core.
- A reference integration uses a bespoke DB layer; Doctrine is a separate concern.
- A production-validated reference exposes a Symfony Forms `DataTransformer` for fund ↔ float on currency-typed form fields. This surface belongs in the `forms` sub-package, not in the core.

The host application should pay for what it uses. Optional integrations must be installed as separate Composer sub-packages and configured through their own bundles.

## Decision

Split optional integrations into dedicated Composer packages:

- `finance-money-bundle/serializer` (Symfony Serializer normalizer/denormalizer, JSON-LD or RFC-compliant number formats);
- `finance-money-bundle/forms` (Symfony Forms `MoneyType`, `CurrencyType`, and a `FundToFloatDataTransformer` for the UI ↔ fund bridge);
- `finance-money-bundle/doctrine` (Doctrine DBAL types for `decimal(30, scale)`, `MoneyType` and `CurrencyType` mapped types, schema introspection helpers);
- `finance-money-bundle/messenger` (transport-level adapter for monetary payloads, idempotency key derivation from `Money` values);
- `finance-money-bundle/twig` (Twig filters and form theme fragments);
- `finance-money-bundle/console` (`money:catalogue:list`, `money:catalogue:validate`, `money:rate:warmup`).

Each sub-package:

- depends only on the core `finance-money-bundle/core`;
- provides its own Symfony Bundle class (e.g. `MoneySerializerBundle`);
- has its own `composer.json`, CI matrix, and changelog;
- is versioned in lockstep with the core (`x.y.z` aligned releases);
- ships with its own fixture-based functional tests.

The core exposes the minimum surface the adapters need: `Money::jsonSerialize`, `Currency::code/scale/type`, and a `FromArray` factory on each value object. Adapters MUST NOT extend the core to gain access; they use the public API only.

## Alternatives

1. Bundle all adapters into a single package. Rejected: forces unnecessary dependencies in every host application; contradicts the high-load requirement (smaller deployable surface).
2. Use Symfony's `framework-bundle` extras. Rejected: those are configuration, not code; they cannot ship Doctrine types or Twig extensions.
3. Provide a single `MoneyBundle` with `if (class_exists(...))` guards. Rejected: encourages accidental coupling and prevents static analysis.

## Consequences

- The core's `composer.json` declares only `php: ^8.2`, `ext-bcmath: *`, and a small set of PSR interfaces;
- adapters may evolve independently as long as the core's public API is stable;
- the bundle matrix CI must include the empty-core case (no adapters) as a green baseline;
- the total dependency surface for a high-load deployment that uses only the core is minimal.

## Follow-up

- set up a monorepo with one Composer package per sub-package, each with its own test matrix;
- add an integration test that consumes the core without any optional adapter;
- add a `composer.json` `suggest` block in the core listing available sub-packages with a one-line description;
- add a release script that bumps aligned versions across sub-packages.

## Acceptance criteria

- `composer require finance-money-bundle/core` works without any optional dependency;
- removing the core's `require-dev` does not break any adapter build;
- the bundle matrix CI reports a green baseline on the empty-core configuration.
