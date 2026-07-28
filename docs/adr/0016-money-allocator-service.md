---
project_slug: finance-money-bundle
doc_type: architecture_decision_record
applicable_roles: [architect]
version: 1
doc_slug: adr_0016_money_allocator_service
status: proposed
date: 2026-07-28
supersedes: null
related: [adr_0004, adr_0013]
tags: [allocation, service, ratios, target_allocation, public_api, immutability, backwards_compat]
---

# ADR-0016: `MoneyAllocator` as a Separate Service Alongside `Money::allocate`

## Status

Proposed (target: accepted at end of Wave 1, after DE-007 closes).

## Context

`Money::allocate(int $parts): array` ships today with deterministic
residual absorption. The contract answers the "split N equal ways"
question well, but the real-world split questions are richer:

- **Proportional splitting**: split `100.00 EUR` into shares weighted
  `[30, 30, 40]` (or `[0.3, 0.3, 0.4]` percentages). The current
  `allocate(3)` produces `[33.34, 33.33, 33.33]` which is equal, not
  proportional.
- **Target-driven allocation**: split `100.00 EUR` so that the first
  share is exactly `40.00 EUR`, the second exactly `35.00 EUR`, and
  the residual `25.00 EUR` absorbs whatever rounding noise the
  targets introduced. The current API offers no way to express this.
- **Negative-amount allocation**: `Money::allocate(int)` already
  absorbs the residual in the sign direction (cross-link
  `src/Money.php::allocate()`, line 309 onward). A proportional
  variant must preserve that property.

These questions come from production deployments (profit-share
splits, expense allocations, exchange-side ticket balancing) and
the current API forces every consumer to re-implement the
proportional algorithm against `Money::canonicalString()` and
intdiv — exactly the kind of "every consumer ships a bug" pattern
the bundle is meant to prevent.

Two architectural choices exist:

1. **Extend `Money::allocate()`** with new variants. Rejected:
   grows the public surface of a `final readonly` value object in
   ways that depend on the use case, and forces every caller to
   know about all the variants even when they only need one.
2. **Add a separate service class** that owns the allocation
   algorithms. The `Money::allocate(int)` API is frozen; the new
   service ships algorithms that name themselves.

This ADR commits to (2). The service is distinct from the value
object, but lives in the same package, so Symfony autowiring
picks it up automatically.

## Decision

### 1. New service class

`src/Service/MoneyAllocator.php`:

```php
final readonly class MoneyAllocator
{
    public function byRatios(MoneyInterface $total, RatioBag $ratios): array;

    public function toTargets(MoneyInterface $total, TargetBag $targets): Money;
}
```

Both methods:

- return a `list<MoneyInterface>` (for `byRatios`) or a `MoneyInterface`
  (for `toTargets`) whose sum equals the input `total` within the
  currency's scale (validated by a round-trip property test);
- preserve the receiver's sign: a negative `total` produces
  negative shares, and the residual is absorbed in the sign
  direction, matching `Money::allocate(int)` semantics;
- use the rounding mode from `RoundingMode::HALF_UP` by default,
  with an optional `?RoundingMode $mode = null` parameter (cross-link
  ADR-0013);
- fail loudly: empty ratios or targets raise `InvalidArgumentException`;
  negative count of parts is rejected as today.

### 2. Argument shape

The argument types are value objects, not raw arrays, to prevent
the most common caller bugs:

```php
final readonly class RatioBag
{
    /** @param list<int|float|Decimal> $ratios */
    public static function of(array $ratios): self;
    public function isEmpty(): bool;
    public function count(): int;
    public function toArray(): array;
}

final readonly class TargetBag
{
    /** @param list<MoneyInterface> $targets */
    public static function of(array $targets): self;
    public function isEmpty(): bool;
    public function count(): int;
    public function sum(): MoneyInterface;
    public function toArray(): array;
}
```

Both bags are `final readonly`. They expose a `of(array)` named
constructor and a `toArray()` accessor for round-trip convenience
in tests. No public constructor.

### 3. Algorithm contract

`byRatios`:

1. Normalise the ratios to a common denominator (BCMath scale = max
   input scale + 1, to avoid losing resolution on float ratios).
2. Compute each share as
   `share = total * ratio / sum(ratios)` quantised to the
   currency's scale under the requested mode.
3. Compute the residual `total - sum(shares)` and absorb it into
   the first `abs(residual)` indices in input order.
4. The result is a list of length `count(ratios)` whose sum is
   exactly `total` within the currency's `scale()`.

`toTargets`:

1. Sum the targets; if the sum is greater than the total, raise
   `InvalidArgumentException` (the targets cannot fit). If the sum
   equals the total, return a zero-money bag unchanged in the
   caller's currency.
2. Compute the residual `total - sum(targets)` in the currency's
   scale. If the residual is non-zero, the caller's `residualSink`
   (an optional `MoneyInterface` argument) absorbs it, defaulting
   to a new zero-value `Money` of the same currency.
3. Return the residual sink and the targets, in that order, in a
   `MoneyAllocatorResult` DTO:

```php
final readonly class MoneyAllocatorResult
{
    public function __construct(
        public MoneyInterface $residual,
        /** @var list<MoneyInterface> */
        public array $targets,
    ) {}
}
```

### 4. Old API is untouched

`Money::allocate(int $parts): array` is NOT modified.

- The existing signature, behaviour, and test surface stay
  verbatim.
- `Money::allocate()` is marked `@deprecated` in the docblock
  only after the `MoneyAllocator::byRatios()` API has shipped
  for one full minor release. The deprecation note tells callers
  to migrate to `MoneyAllocator::byRatios()` when they need
  proportional semantics, not for the `int`-parts case. The
  migration path is one PR-sized refactor: replace
  `$money->allocate(3)` with `$allocator->byRatios($money, RatioBag::of([1, 1, 1]))`
  at every call site.
- Removal is forbidden in the 1.x line; the `@deprecated` marker
  carries a removal target of 2.0 (cross-link ADR-0010 release
  policy).

### 5. Symfony integration

The bundle registers the service through
`Resources/config/services.php`:

```php
->set(MoneyAllocatorInterface::class, MoneyAllocator::class)
    ->public(false);
```

A new `MoneyAllocatorInterface` ships in `src/Contract/` so
consumers can type-hint against the interface and substitute
their own implementation (for example, an
allocation-via-database implementation that splits ledger entries
atomically).

### 6. Test surface

- `tests/Unit/Service/MoneyAllocatorByRatiosTest.php`: 12
  hand-crafted vectors (positive/negative totals, integer/float
  ratios, ratios summing to > 1, ratios summing to < 1, single
  ratio, many ratios, scale mismatches between ratios and
  currency, residual absorption).
- `tests/Unit/Service/MoneyAllocatorToTargetsTest.php`: 8
  hand-crafted vectors (sum < total, sum == total, sum > total,
  empty targets, single target, targets of varying currencies
  — last case raises `CurrencyMismatchException`, cross-link
  ADR-0004).
- `tests/Property/MoneyAllocatorTest.php`: for 200 random
  (total, ratios, mode) tuples, the round-trip identity holds:
  `sum(allocator->byRatios($t, $r, $m)) === $t`.
- `tests/Unit/Money/AllocateTest.php`: existing test surface
  unchanged. No test is removed.

### 7. Documentation surface

- `docs/components/money-allocator.md` (new file): C4-style
  description of the service, its public methods, and the
  per-algorithm complexity. Cross-link `docs/components/money.md`.
- `docs/contracts/money-allocator.md` (new file): the
  `MoneyAllocatorInterface` contract with per-method signatures
  and failure modes. Cross-link `docs/contracts/README.md`.
- `docs/components/README.md` and `docs/contracts/README.md`
  append the new entries.

## Alternatives

1. Add `Money::allocateByRatios()` and `Money::allocateToTargets()`
   as direct methods. Rejected: grows the `Money` value-object
   surface with two more methods that share little code with the
   existing `allocate(int)`; future allocation variants
   (`allocateByWeights`, `allocateUsingTaxTable`) would each
   add another method.
2. Ship the service in `finance-money-bundle/allocator` as a
   separate sub-package. Rejected: allocation is core semantics,
   not an integration concern; the architectural boundary ADR-0008
   draws for sub-packages is "external integrations", not
   "algorithm variants".
3. Use string-typed mode parameters (`'half_up'`, `'half_even'`)
   instead of the `RoundingMode` enum. Rejected: loses static
   analysis gains and diverges from ADR-0013.
4. Make `MoneyAllocator` a static class. Rejected: prevents
   Symfony autowiring, prevents host applications from
   substituting their own implementation, and confuses the
   high-load readiness story (a static class cannot be
   profiled as a service).

## Consequences

- The `Money` value-object surface is unchanged; its allocation
  semantics are frozen in 1.x.
- A new value-object pair (`RatioBag`, `TargetBag`) and one DTO
  (`MoneyAllocatorResult`) ship, all `final readonly`.
- A new service interface (`MoneyAllocatorInterface`) and a
  default implementation (`MoneyAllocator`) ship in the core.
- The bundle's Symfony container exposes the service via
  autowiring on the interface.
- The production-readiness checklist v1.0.0 blocker
  "Allocation API" (currently a `⚠️ partial`) closes to
  `✅ ready` once `MoneyAllocator` ships with tests and docs.
- The docblock `@deprecated` on `Money::allocate(int)` is a
  forward-looking marker only; no source-level deprecation
  notice is added in this change.

## Follow-up

- implement `RatioBag`, `TargetBag`, `MoneyAllocatorResult`,
  `MoneyAllocatorInterface`, and `MoneyAllocator` (developer
  task, immediately after this ADR is accepted — see `DE-NNN`
  proposal);
- wire Symfony autowiring in `Resources/config/services.php`
  (developer task);
- write the per-algorithm test files and property-based tests
  (developer task);
- add `docs/components/money-allocator.md` and
  `docs/contracts/money-allocator.md` (architect task);
- update the README's "Working with money" section to show
  `MoneyAllocator` in a worked example (architect task, reviewed
  by developer);
- add the per-suite baseline entries to `bench/` for
  `MoneyAllocator::byRatios()` and `::toTargets()` (developer
  task, paired with ADR-0015 follow-up);
- close production-readiness checklist rows (architect task).

## Acceptance criteria

- existing `tests/Unit/Money/AllocateTest.php` runs unchanged;
- `MoneyAllocatorInterface` and its default implementation are
  autowired in the Symfony container;
- every test in the new `tests/Unit/Service/` directory passes;
- the property-based test asserts the sum identity for 200
  random tuples within the currency's `scale()`;
- the bag value objects reject empty input with
  `InvalidArgumentException`;
- `Money::allocate(int)` keeps its signature, behaviour, and
  docblock verbatim;
- the Symfony bundle's `Resources/config/services.php` exposes
  the service under `MoneyAllocatorInterface` for autowiring;
- `docs/components/money-allocator.md` and
  `docs/contracts/money-allocator.md` ship with per-method
  signatures and per-method failure modes.
