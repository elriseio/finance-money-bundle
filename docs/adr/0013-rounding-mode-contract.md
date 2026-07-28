---
project_slug: finance-money-bundle
doc_slug: adr_0013_rounding_mode_contract
doc_type: architecture_decision_record
applicable_roles: [architect]
version: 1
status: proposed
date: 2026-07-28
supersedes: null
related: [adr_0002, adr_0004, adr_0016]
tags: [rounding, contract, decimal, allocation, precision, public_api]
---

# ADR-0013: Rounding-Mode Contract on Per-Operation Signatures

## Status

Proposed (target: accepted at end of Wave 1, after `DE-007` closes).

## Context

`Decimal\RoundingMode` already exists as a backed enum with seven cases
(`HALF_UP`, `HALF_EVEN`, `HALF_DOWN`, `DOWN`, `UP`, `CEILING`, `FLOOR`)
and the `Decimal\Math` facade exposes a `quantize(value, scale, mode)`
operation. But the public `MoneyInterface` does not declare which mode
each operation uses. The current behaviour is implicitly tied to the
underlying BCMath helper, which is `FLOOR` for negative-zero bias and
`HALF_UP` for half-step, depending on the helper signature.

This omission is a contract hole. Production deployments have to
choose between:

- every node in the cluster rounding the same way by accident,
  which works until a contributor changes a default;
- a global rounding policy object passed through service configuration,
  which couples every consumer's policy to the bundle's container;
- a per-operation mode parameter, which makes the policy local and
  auditable but expands the public API surface by one argument.

The banking precedent is unambiguous: rounding is a per-operation
decision, not a global default. A `divide()` operation that allocates
a ledger entry rounds `FLOOR`; the same `divide()` that splits a bill
among friends rounds `HALF_UP`; the same `divide()` that converts to
a fractional share rounds `CEILING`. Shipping a single global default
ships a bug.

The contract must:

1. state the default mode for each operation explicitly;
2. allow host code to override the default per call site;
3. preserve the existing behaviour for callers that pass no mode
   (no silent breaking change in the 1.x line);
4. limit the surface growth to the operations that actually produce
   a residual (`divide`, `allocate`, `toTargets`, future `sqrt`).

## Decision

### 1. Default table per operation

| Operation                                       | Default mode | Rationale                                                     |
| ----------------------------------------------- | ------------ | ------------------------------------------------------------- |
| `Money::plus`, `minus`                          | identity     | Same-scale addition is exact; cross-scale uses the receiver's scale and rounds `HALF_UP` only when the operand carries extra precision (rare: cross-currency `convert()` result feeding into `plus`). |
| `Money::multipliedBy`                           | `HALF_UP`    | Multiplication of two operands at scale `n + m` produces scale `n + m`, then quantises to the currency's scale. |
| `Money::dividedBy`                              | `HALF_UP`    | Same rationale; documented as the default; banker's rounding opt-in via `HALF_EVEN`. |
| `Money::allocate(int)`                          | `FLOOR`      | The residual is currently absorbed deterministically by lower index without rounding — the deterministic residual unit is in the receiver's sign direction. No `Decimal` rounding occurs. |
| `MoneyAllocator::byRatios()`                    | `HALF_UP`    | Proportional splitting expects equal treatment; `HALF_UP` matches the user-facing expectation. |
| `MoneyAllocator::toTargets()`                   | `HALF_UP`    | Sum-of-targets will not equal the source unless the host rounds; `HALF_UP` makes the residual deterministic. |
| `Money::convert()` (via provider rate)          | `HALF_UP`    | Conversion result carries noise from the rate; `HALF_UP` is the most common bank default. |
| `Money::format()`                               | `DOWN`       | Display rounding is always truncate toward zero on the displayed scale (formatter owns the residual). |

### 2. API extension shape

Operations that can produce a residual grow one optional
`?RoundingMode` parameter, defaulting to the value in the table above:

```php
public function dividedBy(Decimal|int|string $divisor, ?RoundingMode $mode = null): self;
public function multipliedBy(Decimal|int|string $factor, ?RoundingMode $mode = null): self;
public function convert(
    Currency $target,
    ExchangeRateProviderInterface $provider,
    ?DateTimeImmutable $at = null,
    ?RoundingMode $mode = null,
): self;
```

`plus`, `minus`, and `format()` keep their existing signature. The
internal scale alignment path uses the default from the table above
when the operation does not accept a mode argument.

### 3. Cross-scale `plus` and `minus`

Cross-scale `plus` and `minus` (the receiver at scale `s1`, the
operand at scale `s2`, `s1 != s2`) is a corner case that the current
implementation guards against by rejecting the operation up front
when the currencies differ. For same-currency cross-scale additions,
the receiver's scale is canonical and the operand is rescaled to
match. The rescale itself uses `HALF_UP`; that decision is documented
in the per-operation default table and is not exposed as an
argument.

### 4. `allocate(int)` stays one-shape

`Money::allocate(int $parts)` is unchanged. The new `MoneyAllocator`
service (ADR-0016) carries the roundable allocation semantics.
This keeps the existing API frozen in 1.x and limits the new mode
parameter to the operations that explicitly benefit from it.

### 5. Documentation surface

`docs/contracts/money.md` grows a "Rounding modes" section that
reproduces the default table, lists the operations that accept an
override, and links to `Decimal\RoundingMode` for the case-by-case
semantics. Each accepting method gains a one-line docblock that
states the default value, e.g.:

```
* @param RoundingMode|null $mode default RoundingMode::HALF_UP; null falls back to default.
```

### 6. Test surface

- One unit test per (operation × mode) combination that pins the
  expected output for a representative vector (e.g.
  `dividedBy(3, HALF_UP) === HALF_UP(1, 0.9999999) === 1.00`).
- A property-based test (`tests/Property/Money/RoundingTest.php`)
  that asserts: for any `Money $m` and any `Decimal|int|string $divisor != 0`,
  `m->dividedBy($divisor, $mode)->multipliedBy($divisor, $mode)`
  equals `m` rounded to the currency's scale under `$mode`.
- A `MoneyAllocatorTest` unit test that asserts `byRatios` produces
  exactly the source amount (sum of allocations) under `HALF_UP`.

## Alternatives

1. Make rounding mode a constructor argument on `Money`. Rejected:
   a `Money` instance is the answer to the question "what value does
   the application hold right now"; rounding policy is a property of
   the operation, not of the value.
2. Add a `MoneyContext` value object passed through every operation.
   Rejected: doubles the argument count of every public method and
   shifts the API twice in 1.x. Per-operation parameter is more
   surgical.
3. Document a global default without exposing per-call override.
   Rejected: locks every host application to one mode.
4. Add the mode parameter to `plus`/`minus` too. Rejected: those
   operations are exact at equal scale and the cross-scale case is
   rare; expanding the surface for rare cases violates ADR-0004
   ("minimal public surface, stable in 1.x").

## Consequences

- The public `MoneyInterface` grows three new optional parameters
  (`dividedBy`, `multipliedBy`, `convert`); existing call sites
  compile and run unchanged.
- The canonical default table is the single source of truth for
  rounding policy and is mirrored in `docs/contracts/money.md`,
  `docs/components/money.md`, and the per-method docblocks.
- `Decimal\RoundingMode` remains the enum of record; no new enum
  class is introduced.
- A future `Money::sqrt()` or similar operation inherits the
  same default table with the override parameter optional.
- `MoneyAllocator::byRatios()` and `toTargets()` (ADR-0016) accept
  the same `?RoundingMode` parameter as the rest of the
  roundable surface, unifying the policy surface.

## Follow-up

- implement the signature change on `Money::dividedBy`,
  `Money::multipliedBy`, and `Money::convert` (developer task,
  immediately after this ADR is accepted — see `DE-NNN` proposal);
- implement the contract test matrix (developer task);
- update `docs/contracts/money.md` and `docs/components/money.md`
  with the default table (architect task);
- cross-link from `docs/ROADMAP.md` Wave 1 acceptance criteria
  (architect task);
- cross-link from `Decimal\RoundingMode` docblock to this ADR
  (developer task).

## Acceptance criteria

- existing `tests/Unit/Money/ArithmeticTest.php` runs unchanged
  under the new defaults;
- new `tests/Property/Money/RoundingTest.php` passes on PHP 8.3 / 8.4;
- a round-trip test (`div * mul === m`) holds for every (mode × divisor)
  combination where the divisor is a non-zero rational with terminating
  decimal expansion at the currency's scale;
- the canonical default table is reproduced verbatim in
  `docs/contracts/money.md` and on every per-method docblock that
  accepts a mode parameter;
- `Money::allocate(int)` remains untouched; all 1.x call sites
  compile without warning.
