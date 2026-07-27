---
project_slug: finance-money-bundle
doc_slug: adr_0010_release_lifecycle_and_observability
doc_type: architecture_decision_record
applicable_roles: [architect]
version: 1
status: proposed
date: 2026-07-27
supersedes: null
related: [adr_0007, adr_0008, adr_0009]
tags: [release, observability, security, support, changelog, runbook]
---

# ADR-0010: Release Lifecycle, Observability, and Operational Readiness

## Status

Proposed (target: accepted at end of Wave 6 in `docs/ROADMAP.md`).

## Context

The bundle must be releasable and operable. "Releasable" means:

- a clear, predictable release cadence with explicit support windows;
- a changelog that lists every public API change with migration notes;
- a security policy with a private disclosure channel and a published CVE policy;
- a versioned upgrade path with a one-page migration guide per major version.

"Operable" means:

- the host application can diagnose failures in production without reading the bundle's source;
- the bundle exposes a `/money/health` endpoint and CLI commands for catalogue validation, rate warmup, and metrics;
- a runbook documents the first 30 minutes of incident triage (cross-link `docs/RUNBOOK.md`).

## Decision

### Release cadence

- one major version per year at most;
- one minor version per month with non-breaking additions;
- patch versions as needed for security and high-severity bugs;
- long-term support: the latest major and the previous major receive security patches for 12 months each.

### Compatibility policy

- public API surface (Contracts in `src/Contract/`) is `1.x` stable for the lifetime of the major;
- optional adapter packages follow Symfony's support window;
- breaking changes are introduced only in a new major, gated by a 6-month deprecation window with runtime deprecation notices.

### Security

- a `SECURITY.md` policy at the repository root;
- a private disclosure channel (e-mail) listed in the policy;
- a CI step that runs `composer audit` and `phpstan` with security rules;
- a signed release workflow with `cosign`-compatible attestations.

### Observability

- a `bin/console money:catalogue:list` command for inspecting the bundled catalogue;
- a `bin/console money:rate:warmup` command for pre-loading the cache;
- a `bin/console money:health` command reporting the bundle version, catalogue version, provider status, cache status, and metrics endpoint;
- structured JSON logs through the `money` channel (PSR-3);
- a `/money/health` HTTP endpoint, mounted through a `Controller` in the optional HTTP integration sub-package.

### Operational documentation

- a `docs/RUNBOOK.md` covering first 30 minutes of incident triage (cross-link existing file);
- a `docs/operations/high-load.md` capturing the high-load budget and benchmark results (cross-link ADR-0009);
- a `docs/operations/capacity-planning.md` documenting the reference load and the capacity scaling formula;
- a `CHANGELOG.md` maintained in Keep-a-Changelog format, with a `UPGRADE-1.x.md` per major;
- a `SUPPORT.md` listing the current support window and the end-of-life schedule.

### Compatibility matrix

- declared in the README: PHP 8.2 / 8.3 / 8.4, Symfony 7.1 / 7.2 / 7.3, BCMath required, ext-intl optional;
- a `composer.json` `require` block enforces the matrix;
- a CI matrix exercises the declared combinations.

## Alternatives

1. Follow the host's release cadence instead of declaring one. Rejected: predictability is part of the contract.
2. Use a third-party status page. Rejected: status pages are for service-level reporting; the bundle is a library, not a service.
3. Emit deprecation notices only at compile time. Rejected: runtime deprecation messages catch application code that uses the deprecated API.

## Consequences

- Host applications can plan upgrades with a one-year horizon.
- Security disclosures are private by default and become public through a defined process.
- Operators can answer "is the bundle healthy?" in seconds.
- Documentation drift is detected by link checkers in CI.

## Follow-up

- write `SECURITY.md`, `CHANGELOG.md`, `SUPPORT.md`, and `UPGRADE-1.0.md`;
- implement the `money:` console commands;
- add the `/money/health` HTTP route through the optional HTTP sub-package;
- add a release script that creates a signed tag, builds the changelog, and publishes the package.

## Acceptance criteria

- the first `1.0.0` release ships with a green `make bench`, `make load`, `make chaos`, and a complete support matrix;
- a `1.1.0` release within 30 days of Symfony 7.3 minor releases;
- every public API change ships with a CHANGELOG entry, an UPGRADE note when breaking, and a deprecation notice when applicable.
