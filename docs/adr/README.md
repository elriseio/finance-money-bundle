# Architecture Decision Records

This directory is the canonical record of architectural decisions for the bundle. Each ADR has a four-digit numeric prefix, a slug, and a YAML front matter that captures status, version, and cross-references.

## Index

| ID | Title | Status | Wave |
|---|---|---|---|
| [0001](0001-establish-core-monetary-boundary.md) | Establish the Core Monetary Boundary | accepted | Wave 0 |
| [0002](0002-decimal-arithmetic-engine.md) | Decimal Arithmetic Engine for the Core | proposed | Wave 1 |
| [0003](0003-currency-value-object-and-registry.md) | Currency Value Object and Registry Contract | proposed | Wave 1 |
| [0004](0004-money-value-object-contract.md) | Money Value Object and Public Contract | proposed | Wave 1 |
| [0005](0005-fund-converter-contract.md) | FundConverter Contract for External Representation Conversion | proposed | Wave 2 |
| [0006](0006-exchange-rate-provider-contract.md) | Exchange Rate Provider Port and Decorator Strategy | proposed | Wave 2 |
| [0007](0007-symfony-bundle-integration.md) | Symfony Bundle Integration Surface | proposed | Wave 3 |
| [0008](0008-optional-adapters-separation.md) | Optional Adapters as Separate Sub-Packages | proposed | Wave 5 |
| [0009](0009-high-load-runtime-guarantees.md) | High-Load Runtime Guarantees and Release Gates | proposed | Wave 4 |
| [0010](0010-release-lifecycle-and-observability.md) | Release Lifecycle, Observability, and Operational Readiness | proposed | Wave 6 |
| [0011](0011-integration-load-testing-pipeline.md) | Integration Load-Testing Pipeline under `itests/` | proposed | Wave 7 |

## Status Definitions

- `proposed`: written but not yet implemented or accepted.
- `accepted`: ratified by the architect and at least one implementation in progress; supersedes no other ADR.
- `superseded`: replaced by a later ADR with a `supersedes` link in the front matter.
- `deprecated`: kept for reference, no longer used; replacement identified in the body.

## Wave Map

- **Wave 0 (active):** boundary and high-load intent (0001).
- **Wave 1:** core decimal, currency, money contracts (0002, 0003, 0004).
- **Wave 2:** external representation and exchange-rate port (0005, 0006).
- **Wave 3:** Symfony Bundle integration (0007).
- **Wave 4:** high-load runtime guarantees and benchmarks (0009).
- **Wave 5:** optional adapters as separate sub-packages (0008).
- **Wave 6:** release lifecycle, observability, operations (0010).
- **Wave 7:** integration load-testing pipeline (0011).

## Cross-References

- `docs/ROADMAP.md` — wave definitions and acceptance criteria.
- `docs/RUNBOOK.md` — operational triage.
- `docs/architecture/STATUS.md` — current state of the project.
- `docs/architecture.md` — top-level architecture.
- `docs/contracts/` — public contracts that the ADRs govern.
