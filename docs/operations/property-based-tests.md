# Property-Based Tests

The Property testsuite locks invariants of the core value objects with generated inputs. It runs through `composer test:property` and is part of `composer guard`.

## Reproducibility

`tests/Property/bootstrap.php` sets `ERIS_SEED=20260727` when the caller does not provide a seed. Local and CI runs therefore generate the same sequence by default. To reproduce another sequence, set `ERIS_SEED` explicitly before running the suite.

Each property executes 1000 iterations. Eris reports the seed and shrunk counter-example when an invariant fails.

## Generator Space

- Decimal minor values: integers from `-1000000000000` through `1000000000000`.
- Decimal scales: integers from `0` through `8`.
- Money minor values: integers from `-1000000000000` through `1000000000000` at scale `2`.
- Allocation sizes: integers from `1` through `50`.
- Registry extension sizes: integers from `0` through `25` in addition to the test-suite seed (the bundle ships no curated baseline; tests build their own registry inline via `CurrencyRegistry::fromCatalogue(...)`).
- Currency codes: bounded selections from canonical ISO codes; the test suite uses a hard-coded set of 8 codes (BTC, ETH, USDT, USD, EUR, GBP, JPY, XOF) for property-based fuzzing.

## Locked Invariants

- [`tests/Property/Decimal/InvariantsTest.php`](../../tests/Property/Decimal/InvariantsTest.php): addition/subtraction inverse, HALF_UP quantization, canonical-string round trip.
- [`tests/Property/Currency/InvariantsTest.php`](../../tests/Property/Currency/InvariantsTest.php): reflexive identity, ISO code preservation, unique curated codes.
- [`tests/Property/CurrencyRegistry/InvariantsTest.php`](../../tests/Property/CurrencyRegistry/InvariantsTest.php): registration visibility, value identity, and exact registry size.
- [`tests/Property/Money/InvariantsTest.php`](../../tests/Property/Money/InvariantsTest.php): associative and commutative addition, multiplication by zero, exact allocation, and BCMath-compatible comparison.

## Extending the Suite

When a public method is added, identify its algebraic or contract invariant, add a bounded generator that includes zero and boundary values, and include the input values in assertion messages. Keep generated values within the documented domain and avoid random calls outside Eris so the configured seed remains authoritative.
