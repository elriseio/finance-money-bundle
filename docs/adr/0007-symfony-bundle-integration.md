---
project_slug: finance-money-bundle
doc_slug: adr_0007_symfony_bundle_integration
doc_type: architecture_decision_record
applicable_roles: [architect]
version: 1
status: proposed
date: 2026-07-27
supersedes: null
related: [adr_0001, adr_0003, adr_0004, adr_0005, adr_0006, adr_0010]
tags: [symfony_bundle, di, configuration, compiler_pass, performance, high_load, supported_versions]
---

# ADR-0007: Symfony Bundle Integration Surface

## Status

Proposed (target: accepted at end of Wave 3 in `docs/ROADMAP.md`).

## Context

The reference archive confirms a stable Symfony Foundation contract:

- A production-grade Symfony app exposes a `Kernel` extending `AbstractKernel` and using `MicroKernelTrait` (example: a long-running RoadRunner worker for currency conversion).
- A `Configuration` tree (per-environment config files plus a `Configuration` class) drives platform configuration for the host application.
- Bundles follow the standard `Symfony\Component\HttpKernel\Bundle\Bundle` shape (a representative production deployment has dozens of bundles per host application).

The bundle must be a first-class Symfony bundle: container extension, configuration tree, compiler pass, autoconfiguration, environment-aware defaults, and a clean public services API. It must work with PHP-FPM, RoadRunner, Swoole, FrankenPHP, and Symfony Messenger consumers. It must not require Doctrine, Twig, Forms, or Serializer at runtime.

## Decision

Ship the bundle under the canonical name `elriseio/finance-money-bundle` with the PSR-4 root namespace `Elrise\Finance\Bundle\Money\` (the source root is `src/` and the bundle class lives in `src/ElriseFinanceMoneyBundle.php` following Symfony bundle naming conventions). Ship `MoneyBundle` as a real Symfony bundle:

- bundle class `Elrise\Finance\Bundle\Money\ElriseFinanceMoneyBundle` extends `Symfony\Component\HttpKernel\Bundle\Bundle`;
- `DependencyInjection\Configuration` (class `Elrise\Finance\Bundle\Money\DependencyInjection\Configuration`) defines the tree:
  - `catalogue` (path, frozen snapshot version, custom currency registrations, allow/deny lists);
  - `default_currency` (fallback code, locale);
  - `rounding` (default mode, scale policy);
  - `providers.exchange_rate` (ordered provider list, cache, observability, fallback policy);
  - `providers.fund_converter` (default rounding, external-multiplier registry);
  - `serializer` (default format, optional enable);
  - `forms` (default money type, scale policy);
  - `doctrine` (column types, optional enable);
  - `observability` (logger channel, metrics).
- `DependencyInjection\ElriseFinanceMoneyExtension` loads the configuration and wires services;
- a `Compiler\CatalogueValidationPass` verifies the catalogue at compile time and refuses to boot when the declared catalogue version mismatches the bundled snapshot;
- a `Compiler\HighLoadGuardPass` rejects unsafe wiring in long-running worker profiles (e.g. blocking HTTP providers, unbounded in-memory caches);
- `Resources/config/services.php` and `Resources/config/catalogue.json` ship as versioned resources;
- a `MoneyBundleProfiler` extension provides diagnostic output (`bin/console debug:container --tag=money.provider`, `bin/console money:catalogue:list`).

Supported Symfony versions are explicit: `^7.1` LTS, `^7.2`, `^7.3`. The bundle will follow Symfony's standard support window and add a new minor release within 30 days of each new Symfony minor.

## Alternatives

1. Ship only the core as a library and let host applications wire services manually. Rejected: hosts reinvent incompatible wiring; this is the failure mode the bundle is meant to remove.
2. Rely on autoconfiguration alone. Rejected: high-load deployments need explicit compile-time guarantees that autoconfiguration cannot provide.
3. Use Symfony's MicroKernelTrait as the bundle's entry point. Rejected: bundles must not embed a kernel; the host application owns the kernel.

## Consequences

- The bundle can be enabled with a single line in `config/bundles.php`.
- The container compile pass guarantees the catalogue is valid before any request runs.
- High-load deployments get explicit guardrails at compile time, not surprises in production.
- A versioned, supported Symfony matrix reduces the upgrade risk for host applications.

## Follow-up

- implement `MoneyBundle`, `MoneyExtension`, `Configuration`, and the two compiler passes (developer task, Wave 3);
- add a fixture-based functional test that boots a minimal Symfony app and verifies the services are registered with the expected tags;
- add a matrix CI job that runs the test suite on PHP 8.2 / 8.3 / 8.4 against Symfony 7.1 / 7.2 / 7.3;
- record benchmark target: container compile time delta `< 50ms` versus a baseline empty bundle.

## Acceptance criteria

- the bundle is registered by the host application with one line;
- the catalogue validation pass fails the build when the JSON is missing, malformed, or version-mismatched;
- the high-load guard refuses configurations that would block in long-running workers;
- the bundle supports PHP 8.2 / 8.3 / 8.4 and Symfony 7.1 / 7.2 / 7.3 with the same source.
