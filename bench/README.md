# bench/ — micro-benchmarks

## What this is

`bench/` is the synthetic-shape micro-benchmark layer. It uses
`phpbench/phpbench` to measure the bundle's monetary hot paths
(`Decimal\Decimal`, `Money`, currency conversion, etc.) against
hand-crafted shapes that exercise specific micro-codepaths.

## What this is not

`bench/` is **not** the integration load-testing layer. The
integration load-testing subsystem lives at
[`itests/`](../itests/README.md) (see ADR-0011) and runs the
real bundle hot paths under seeded, multi-worker load via the
canonical scenarios (`decimal_arithmetic`,
`currency_conversion`, `fund_converter`, `exchange_rate_cache`).
The two layers are complementary: `bench/` exercises the
micro-shape to characterise per-call cost, `itests/` exercises
the realistic shape to characterise end-to-end load behaviour.
The CI smoke gate (`.github/workflows/itests-smoke.yml`) gates
on `itests/`, not on `bench/`; bench runs are opt-in via
`composer bench`.
