# Money Component

## Purpose

Represent an amount together with its currency and provide immutable arithmetic with deterministic decimal semantics.

## Inputs

- validated decimal amount as a string or supported scalar input;
- currency code or `Currency` value object;
- explicit operation scale and rounding policy where required.

## Outputs

- a new immutable `Money` value;
- comparison results;
- allocation results that preserve the total;
- domain exceptions for invalid or incompatible operations.

## Invariants

- amount is normalized to the currency scale or an explicitly selected operation scale;
- arithmetic does not use binary floating-point internally;
- addition, subtraction, and comparison require equal currencies;
- mutation methods do not alter the original instance;
- allocation distributes residual units deterministically;
- conversion is explicit and requires an exchange-rate provider.

## Failure Modes

| Condition | Expected behavior |
|---|---|
| malformed amount | reject during construction |
| amount exceeds supported scale | reject or apply the explicitly requested rounding policy |
| different currencies in arithmetic | raise currency mismatch error |
| division by zero | raise arithmetic error |
| unavailable conversion rate | raise exchange-rate error |

## Dependencies

The component may depend on the currency contract and decimal arithmetic abstraction. It must not depend directly on Doctrine, HTTP clients, cache implementations, or UI adapters.

## Verification

Contract tests must cover positive, zero, negative, high-scale, boundary-rounding, currency mismatch, division-by-zero, and allocation cases.
