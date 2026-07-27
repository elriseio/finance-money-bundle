---
project_slug: finance-money-bundle
doc_slug: adr_0002_decimal_arithmetic_engine
doc_type: architecture_decision_record
applicable_roles: [architect]
version: 1
status: proposed
date: 2026-07-27
supersedes: null
related: [adr_0001, adr_0003, adr_0006, adr_0007]
tags: [core, arithmetic, bcmath, performance, high_load, worker_safety]
---

# ADR-0002: Decimal Arithmetic Engine for the Core

## Status

Proposed (target: accepted at end of Wave 1 in `docs/ROADMAP.md`).

## Context

The bundle must guarantee deterministic, drift-free monetary arithmetic for high-load Symfony deployments (PHP-FPM, RoadRunner, Swoole, FrankenPHP, Messenger consumers). The current proposal cites two precedents in the local reference archive:

- `<vendor>/precise-number` uses `int $amount + int $exponent` plus `sprintf`/`number_format` for scaling, with `createFromFloat` rounding via `number_format`; this introduces native float round-trips.
- `dashboard/common/components/CurrencyConvertor.php` uses `(float) $amount * (10 ** exponent)` and `int` cast, leaking binary float drift at every step.

Both patterns fail an audit requirement: any float round-trip on the hot path is incompatible with strict monetary correctness. The bundle must instead centralize decimal scaling on BCMath (or an equivalent pure-string decimal layer) and reserve `float` for display adapters only.

## Decision

Adopt a `Decimal\Decimal` value type as the internal arithmetic primitive of the core:

- representation is a pair of (signed integer minor units, non-negative integer scale), both immutable and `final readonly`;
- all arithmetic operations (`plus`, `minus`, `multipliedBy`, `dividedBy`, `negated`, `abs`, `compare`, `allocate`, `quantize`) are implemented through `bcadd`, `bcsub`, `bcmul`, `bcdiv`, `bccomp`, `bcadd(..., '0.5*10^-scale', scale)` for HALF-UP, and `bcadd(..., '0.5*10^-scale', scale)` after biasing the LSB down by one unit for HALF-EVEN;
- construction validates input, rejects empty strings, non-numeric, out-of-range, or scale-overflow input, and freezes the result;
- no public method returns a PHP `float`; only a string `toCanonicalString()` and a strict `int` `toMinorUnits()` for the currency exponent.

Rounding modes are an explicit enumeration on the value type (`HALF_UP`, `HALF_EVEN`, `HALF_DOWN`, `DOWN`, `UP`, `CEILING`, `FLOOR`) selected per operation. The default for the public `Money` API is `HALF_UP` because production billing in the reference archive relies on it.

### Backend selection (locked 2026-07-27 by operator)

The core backend is `ext-bcmath` and **only** `ext-bcmath`. The
bundle does not ship alternative decimal backends and does not
consume `brick/math` (or any other third-party decimal library)
transitively. The rationale:

- BCmath is a standard PHP extension, present on every supported
  PHP runtime since 7.x; requiring it keeps the core dependency
  surface at one extension, not one Composer package.
- A `brick/math` adapter would invert the dependency relationship
  (the core would depend on a third-party numeric type for its
  hot path); that inversion is out of scope for a financial
  primitive the bundle must control.
- Any future alternative backend (for example, a pure-PHP fallback
  for runtime environments where BCMath is unavailable, or a
  hardware-accelerated backend) MUST come in through a separate
  Composer sub-package implementing the same internal contract;
  the core continues to assume BCMath.

When BCMath is not loaded, `BcmMathUnavailableException` (DE-005)
is raised at the first construction of `Decimal\Math`. There is no
soft-fail fallback in the core.

## Alternatives

1. Use `brick/math` as the core. Rejected because it ties the bundle to one third-party dependency for a primitive the bundle must control. The bundle may consume `brick/math` from an adapter but must not require it transitively.
2. Use a pure PHP string implementation without BCMath. Rejected because BCMath is required for performance and availability; requiring BCMath keeps the contract simple.
3. Use `int64`/`int128` minor units with implicit decimal point. Rejected because the value loses explicit scale information and forces per-currency conventions; this is exactly the failure mode the bundle is meant to remove.

## Consequences

- The core has zero native float operations on the monetary hot path; benchmark suites can assert this.
- A small and well-defined exception taxonomy covers invalid input, scale overflow, division by zero, and rounding/quantize conflicts.
- Storage and transport adapters must choose between `string` (canonical) and `int` (per-currency) representation; the canonical `string` shape is the reference for contract tests.
- The decimal engine becomes the dependency root for `Money`, `FundConverter`, exchange-rate conversion, and adapters.

## Follow-up

- implement `Decimal\Decimal` and `Decimal\Math` with BCMath under `src/` (developer task, Wave 1);
- add a property-based test (Eris) covering plus/minus/quantize invariants across all rounding modes;
- ban `float` returns and `number_format` use on the hot path through a static check (`tests/Rules/NoFloatOnMoneyHotPathTest.php`);
- record benchmark targets: `> 200k ops/sec` per single thread on `bcadd(bcsub(bcmul))` for scale <= 8 (Wave 4 acceptance).

## Acceptance criteria

- all `Decimal\Decimal` arithmetic uses BCMath only; no
  `brick/math` import lives in `src/Decimal/`;
- rounding mode is explicit and the chosen default matches the production reference;
- public API returns only `string`, `int`, or `bool`;
- contract tests pass on PHP 8.2, 8.3, 8.4 with BCMath available;
  on a runtime where BCMath is not loaded the first
  `Decimal\Math` constructor throws
  `BcmMathUnavailableException` (from DE-005) and the test suite
  treats that as the expected pass condition.
