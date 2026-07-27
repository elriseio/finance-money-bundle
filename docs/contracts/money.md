# Money Contract

## Responsibility

Define the public behavior of immutable monetary values without prescribing persistence or transport details.

## Required Behavior

- construct a value from a decimal amount and currency;
- expose amount and currency without permitting mutation;
- support addition, subtraction, multiplication, division, negation, absolute value, comparison, and allocation;
- reject arithmetic between different currencies;
- preserve deterministic decimal results;
- expose explicit conversion through an exchange-rate provider.

## Representation Rules

The core representation is a decimal string with currency-defined scale. Conversion to float is an edge adapter for display or legacy boundaries only and must never be used as the internal arithmetic representation.

## Error Rules

Errors must be domain-specific and stable enough for callers to distinguish invalid input, unknown currency, currency mismatch, invalid scale, division by zero, and unavailable exchange rates.

## Compatibility Rules

Adding methods may be backward-compatible. Changing scale normalization, rounding, exception behavior, serialization shape, or currency metadata is a compatibility change and requires an ADR plus migration guidance.

## Test Requirements

Every implementation must provide contract tests for construction, normalization, arithmetic, comparison, allocation, mismatch rejection, invalid input, and boundary rounding.
