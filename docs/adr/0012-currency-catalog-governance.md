---
project_slug: finance-money-bundle
doc_slug: adr_0012_currency_catalog_governance
doc_type: architecture_decision_record
applicable_roles: [architect]
version: 2
status: proposed
date: 2026-07-28
supersedes: null
related: [adr_0003, adr_0008, adr_0010, adr_0014]
tags: [currency, catalogue, governance, iso_4217, optional, sub_package, dependency_footprint]
---

# ADR-0012: Currency Catalog Governance and the `finance-currency-list` Sub-Package

> **Revision history**
>
> - **v2 (2026-07-28)** — replace the third-party `umpirsky/currency-list`
>   dependency proposal with a first-party sub-package. Bundle core
>   contract is unchanged; the change moves from "third-party
>   `suggest` block" to "first-party `suggest` block + sub-package
>   contract pinning the `fromExternalCatalogue(iterable)` shape".
> - **v1 (2026-07-28, retracted same session)** — proposed
>   `umpirsky/currency-list` as the bundled source. Retracted when
>   the upstream package was confirmed abandoned (last release ~5
>   years ago; the maintained fork has been quiet for ~3 years).
>   No git-history commit; v1 was authored in the same session as
>   v2 and superseded within the same architect pass.

## Status

Proposed (target: accepted at end of Wave 1, after DE-007 closes).

## Context

ISO 4217 is a moving target: the active list gains new codes (the
Zimbabwean ZiG in 2024, the new Sierra Leone code in 2022) and
retires others (the frank-to-euro transition, the zloty redenomination).
A library that hard-codes the active list at release time carries a
permanent maintenance liability.

The bundle's `Captured Trade-offs` (`docs/architecture/STATUS.md`)
already establish that the core ships no currency catalogue:
`CurrencyRegistry` is generic in-memory storage and the bundle
provides no default seed. That decision is necessary but not
sufficient. The bundle still needs a contract for how a host
application sources the codes it intends to support, and how an
optional convenience package can ship a curated list without
becoming a load-bearing dependency of the core.

The v1 of this ADR proposed `umpirsky/currency-list` (a data-only
PHP package shipping every ISO 4217 code, name, symbol, and ISO
numeric triple) as the bundled source. After the v1 review, that
package was confirmed abandoned: the upstream composer record has
not received a tagged release in roughly five years, the maintained
fork (`umpirsky/currency-list-fork`) has been quiet for roughly
three years, and there is no other Composer package on Packagist
that ships a recent ISO 4217 amendment list as PHP data. The
constraint we owe to ourselves and to consumers is that the
bundle core must function without any third-party or first-party
currency catalogue package installed.

Two precedents inform the redesign:

- The Symfony `symfony/intl` component ships ICU data inside its
  own composer distribution; consumers install one `symfony/intl`
  and receive both the runtime and the data; ICU updates ship as
  new tagged releases.
- The `moneyphp/money` library ships an `ISOcurrencies` interface
  with one implementation that loads from a JSON file and another
  that loads from `moneyphp/iso-currencies`. The latter is a
  separately installed, optional package; the core is decoupled.

The bundle must therefore:

1. ship no catalogue data in the core, ever;
2. expose a contract that any third- or first-party catalogue
   package can satisfy by emitting an iterable of the agreed shape;
3. ship a first-party sub-package `elriseio/finance-currency-list`
   that satisfies the contract out of the box for hosts that want
   the convenience without rolling their own;
4. keep the core's `composer.json` `require` block unchanged
   across the introduction of the sub-package.

## Decision

### 1. Hard invariant: the core works without the sub-package

`elriseio/finance-money-bundle/composer.json` MUST NOT declare
`elriseio/finance-currency-list` in `require` or
`require-dev`. The sub-package is referenced only in the
`suggest` block (per § 5 below).

The bundle's integration test matrix MUST include two lanes:

- **Without sub-package:** core is installed alone; `CurrencyRegistry`
  is empty by default; `Money::of(..., 'EUR')` raises
  `UnknownCurrencyException` until the host registers the code
  via `CurrencyRegistry::mutable()->register(...)`.
- **With sub-package:** the sub-package is installed alongside the
  core; the host can populate the registry from the sub-package
  via `CurrencyRegistry::mutable()->registerAll(CurrencyListProvider::seedItems())`
  (see § 6).

Both lanes MUST be green on the same `main` revision. Drift between
the lanes is a release blocker.

### 2. Core ships no catalogue data

The bundle core composer manifest carries no `Resources/catalogue.*`
file, no static seed in `CurrencyRegistry`, and no startup-time
loader. The core `CurrencyRegistry` constructor returns an empty
registry; this is the documented and tested default.

This decision was already locked in `docs/architecture/STATUS.md`
"Captured Trade-offs" before this ADR was authored. ADR-0012 v2
reaffirms the decision; ADR-0012 v2 alone does not change core
behaviour.

### 3. The contract surface: `fromExternalCatalogue(iterable)`

`CurrencyRegistryInterface` gains one static factory:

```php
public static function fromExternalCatalogue(iterable $items): self;
```

The contract for `$items`:

- each element is an associative array with at minimum `code`
  (string, ISO 4217 alpha-3, uppercase) and `scale` (int, 0..=8)
  keys;
- optional keys are `numeric_code` (int, ISO 4217 numeric) and
  `type` (string, one of the `CurrencyType` enum cases);
- elements with unknown shape are skipped and a structured
  warning is emitted through the registered PSR-3 channel
  (deferred to Wave 6 PSR-3 integration, per ADR-0010; in the
  meantime, the consumer's own logging layer catches the
  factory's `Throwable` if it chooses to);
- duplicate `code` entries raise `UnknownCurrencyException` with
  the conflicting code in the context, so the host application
  learns immediately that the catalogue has drift and must
  reconcile;
- missing required `code` or `scale` raises `UnknownCurrencyException`
  with a `missing_field` context key naming the absent key.

The factory returns a fully populated registry in `Mutable` mode
(see ADR-0003 for the mutability modes). The host application is
responsible for the `mutable()` -> `immutable()` transition once
the catalogue is finalised.

### 4. No live catalogue loader

The bundle does not fetch, parse, or version-track any external
catalogue at runtime. There is no HTTP fetcher, no JSON schema
validator, no file watcher. All catalogue I/O is the host
application's concern. This keeps the high-load hot path free
of network I/O (cross-link ADR-0009 § 1 "Hot-path purity").

### 5. `suggest` block

The core `composer.json` `suggest` block gains one entry:

```json
"suggest": {
    "elriseio/finance-currency-list": "Bootstrap CurrencyRegistry from a curated, first-party ISO 4217 list (no third-party dependency)."
}
```

The block does not reference any abandoned upstream package. The
contract for any future similar package (third-party or otherwise)
is the iterable shape documented in § 3.

### 6. Sub-package contract

The sub-package lives at `elriseio/finance-currency-list`,
`PSR-4` root `Elrise\Finance\CurrencyList\`. It
declares one hard requirement on `elriseio/finance-money-bundle:^1.0`.
It ships:

- `CurrencyList\CurrencyListProvider` (final, non-instantiable):
  - `public static function seedItems(): iterable` — returns the
    exact iterable shape from § 3, so the core's
    `CurrencyRegistry::fromExternalCatalogue(...)` accepts the
    output unchanged;
  - `public static function snapshotDate(): string` — ISO-8601
    date of the data file (`YYYY-MM-DD`), used by the host for
    governance dashboards and by the CI drift-check job in § 7;
  - `public static function snapshotSource(): string` — opaque
    human-readable source descriptor (e.g. `iso-4217-xml-2026-07-15`,
    or `curated-manifest-2026-Q3`), used by the same CI drift
    check to detect that the data was rolled forward and from
    where;
  - no public constructor; the class is a singleton-shaped
    collection accessor.
- `Resources/data/iso4217.php` — the data file as a PHP file
  returning a `list<array{code: string, scale: int, numeric_code?: int, type?: string}>`
  literal. PHP file (not JSON) for zero-I/O hot path: the file is
  autoloaded as a class constant, no `file_get_contents`, no
  `json_decode`.
- A `bin/generate-iso4217.php` script — the generator that turns
  the upstream source into the data file. The script is
  idempotent and produces the same output byte-for-byte given
  the same input. Its presence is the contract's enforcement
  mechanism: when ISO 4217 amends the list, the script's input
  changes, the regenerated data file changes, and the CI drift
  job in § 7 flags the diff.
- A unit test that asserts every emitted entry round-trips
  through `CurrencyRegistry::fromExternalCatalogue(...)` and the
  resulting registry answers `CurrencyRegistry::get($code)` with
  matching `code()`, `numericCode()`, `scale()`, and `type()`.

The sub-package is versioned in lockstep with the core
(`x.y.z` aligned releases, per ADR-0008).

### 7. Drift detection

A new CI job `.github/workflows/currency-drift.yml` runs once per
month on the first day. The job:

1. installs the sub-package at the version pinned in
   `composer.json` `suggest` extras (a separate lockfile for the
   drift job, NOT the application lockfile);
2. invokes `bin/generate-iso4217.php` against a fresh input
   sourced from the upstream that the sub-package's
   generator reads;
3. diffs the generated data file against the committed
   `Resources/data/iso4217.php`;
4. on diff: opens a GitHub issue titled "Currency catalogue drift
   detected — date YYYY-MM-DD -> YYYY-MM-DD" and assigns it to
   the package maintainer;
5. on no diff: exits 0.

The drift job is informational; it does not block the release.
The contract is that the maintainer is notified and acts within
one ISO 4217 amendment cycle (typically a few weeks).

The drift job does NOT read from the upstream source from the
application code path; it is a separate workflow with its own
credentials and its own failure isolation. The application path
remains pure in-memory.

### 8. Consumer-side deprecation policy

When ISO 4217 retires a code, the host application is responsible
for translating references to the retired code (typically to a
successor currency or to a frozen internal code). The bundle
exposes the necessary hooks:

- `CurrencyInterface::type(): CurrencyType` returns one of
  `Active`, `Historic`, `Fundamental` (the `CurrencyType` enum
  as defined in `src/Currency/CurrencyType.php` today);
- retirement detection is the host application's job; the
  sub-package catalogues retirements but the bundle does not
  enforce them;
- the bundle reserves the right to add a `Currency::isRetired()`
  method in a future minor release without declaring it `BC`; the
  canonical source of truth remains the catalogue the host loaded.

### 9. Test surface (core)

- **Property-based test** (`tests/Property/Currency/FromExternalCatalogueTest.php`):
  starting from a frozen golden snapshot of the data file at the
  current minor release, `CurrencyRegistry::fromExternalCatalogue()`
  builds a registry; for each entry, `CurrencyRegistry::get($code)`
  returns a `Currency` with matching `code()`, `numericCode()`,
  `scale()`, and `type()`.
- **Negative tests:**
  - duplicate `code` raises `UnknownCurrencyException`;
  - missing `scale` raises `UnknownCurrencyException` with
    `missing_field` context key;
  - empty input returns an empty registry without error;
  - an entry with `type` set to a `CurrencyType` case string
    is parsed; an entry with `type` set to an unknown string
    is skipped and a structured warning is emitted.
- **Existing tests:** the existing
  `tests/Unit/Currency/CurrencyRegistryTest.php`,
  `ImmutableRegistryTest`, and `MutableRegistryTest` continue to
  pass unchanged.

### 10. Test surface (sub-package, contract-level)

The sub-package's test surface lives in its own repository and
its own CI matrix. The contract surface that the core inherits is:

- `CurrencyListProvider::seedItems()` produces an iterable shape
  that the core's `CurrencyRegistry::fromExternalCatalogue()`
  accepts without modification;
- `CurrencyListProvider::seedItems()` produces `n` entries where
  `n` equals the size of the data file's array literal;
- `CurrencyListProvider::snapshotDate()` returns an ISO-8601
  date string in the `YYYY-MM-DD` shape;
- `CurrencyListProvider::snapshotSource()` returns a
  non-empty string that is reasonably stable across patch
  releases within the same minor.

### 11. Documentation surface

- `README.md` gains a short "Loading a catalogue" section that
  shows two paths: (1) the sub-package convenience path, and
  (2) the host-owns catalogue path calling
  `CurrencyRegistry::mutable()->register(...)` directly. The
  section explicitly states that the bundle works without any
  catalogue package installed.
- `docs/components/currency-registry.md` cross-links ADR-0012
  in its "Catalogue governance" section.
- `docs/contracts/currency-registry.md` carries a one-paragraph
  contract clause: "`CurrencyRegistryInterface::fromExternalCatalogue(iterable)`
  accepts any iterable whose elements satisfy the shape in
  ADR-0012 § 3."
- The sub-package ships its own `README.md` with a "Pairing
  with the core bundle" section that shows the consumer-facing
  call site.

## Alternatives

1. **Ship a frozen snapshot inside `finance-money-bundle` core**
   (rejected, from v1 of this ADR). Forces a per-release update
   commitment on the core bundle; couples the bundle's release
   cycle to ISO 4217's amendment cycle.
2. **Make `elriseio/finance-currency-list` a hard `require`**
   in the core. Rejected: forces the sub-package on every host
   application, contradicting ADR-0008 (optional sub-packages)
   and ADR-0009 (minimal core dependency footprint for high-load
   deployments).
3. **Build the catalogue into the bundle as a generator-driven
   source file** (`bin/generate` writes to `src/Currency/data/`,
   committed). Rejected: the data is then part of the core's
   release artefact; every byte of currency metadata adds to
   the install footprint and the release diff of every consumer.
   The sub-package boundary lets high-load deployments skip the
   data entirely when they own their catalogue.
4. **Implement an HTTP-backed live loader in the core.** Rejected:
   introduces runtime network I/O on the hot path (ADR-0009
   § 1) and creates a re-entrancy problem between catalogue
   loading and conversion.
5. **Force host applications to call `register()` once per
   currency.** Accepted as a coexistence path; not a primary
   contract. The sub-package is the convenience for hosts that
   prefer not to maintain the catalogue themselves.
6. **Vendor a third-party list (e.g. `bryanjlockwood/currency-list`
   or similar) as the sub-package's source.** Accepted as a
   starter position; the generator script can swap sources
   without changing the data file format. The first-party
   sub-package still owns the regulatory responsibility for
   what ships.

## Consequences

- The core's `composer.json` `require` block is unchanged; the
  `suggest` block gains one entry pointing to the first-party
  sub-package.
- A new factory `CurrencyRegistryInterface::fromExternalCatalogue(iterable)`
  ships in `src/Currency/CurrencyRegistry.php`.
- The README gains a "Loading a catalogue" section showing both
  paths (with and without the sub-package).
- The production-readiness checklist item "Sub-packages shipped"
  (`docs/PRODUCTION_READINESS_CHECKLIST.md` blocker #14) is
  partially closed: the contract surface for the optional
  currency catalogue sub-package is defined, the physical
  shipping of the sub-package is a separate work item tracked in
  `Issues/open/developer/`.
- The CI matrix gains a `currency-drift` workflow that produces
  a GitHub issue on amendment-cycle drift.

### What this ADR is NOT

- This ADR does not mandate the shipping of
  `elriseio/finance-currency-list`. It defines the contract
  such a sub-package must satisfy if it ships. Physical shipping
  is a separate task tracked in `Issues/open/developer/`.
- This ADR does not change the core's behaviour. The bundle
  works without the sub-package, with it, and with a host-built
  catalogue interchangeably.

## Follow-up

- implement `CurrencyRegistry::fromExternalCatalogue(iterable)`
  and the matching test surface (developer task, immediately
  after this ADR is accepted);
- add the `suggest` entry to `composer.json` (developer task);
- create the `elriseio/finance-currency-list` repository
  (developer task, paired with this ADR's acceptance);
- ship `Resources/data/iso4217.php`,
  `CurrencyListProvider`, and `bin/generate-iso4217.php` in the
  sub-package (developer task, sub-package scope);
- update `README.md` with the two-path "Loading a catalogue"
  example (architect task, content reviewed by developer);
- add the `currency-drift` CI workflow (developer task);
- cross-link from `docs/components/currency-registry.md` and
  `docs/contracts/currency-registry.md` (architect task);
- cross-link from `docs/ROADMAP.md` Wave 5 acceptance criteria
  (architect task).

## Acceptance criteria

- `composer install` on the core with `--no-suggest` succeeds
  with no change in behaviour versus today;
- `composer require elriseio/finance-currency-list` adds
  the sub-package without modifying the core's `require` block;
- `CurrencyRegistry::fromExternalCatalogue()` accepts the output
  of `CurrencyListProvider::seedItems()` without manual reshaping;
- duplicate `code` in the input raises `UnknownCurrencyException`
  with `code` in the context;
- the property-based round-trip test covers at least 100 randomly
  selected currency entries from the latest committed ISO 4217
  amendment;
- the existing `ImmutableRegistryTest` and `MutableRegistryTest`
  continue to pass unchanged;
- the CI matrix has two lanes (with and without the sub-package);
  both lanes are green on the same `main` revision;
- on currency drift, the `currency-drift` workflow opens a
  GitHub issue within one run, assigns it to the package
  maintainer, and exits 1 (informational; not blocking);
- the bundle core has no `require` or `require-dev` entry for
  the sub-package or any other catalogue source;
- the file `docs/adr/0012-currency-catalog-governance.md` carries
  the v2 marker in front matter and a revision history block at
  the top of the body so v1's umpirsky proposal is visible only
  as a retraction note, not as a current artifact.
