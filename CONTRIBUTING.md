# Contributing

This package is at Wave 1 (bootstrap). The contribution flow lands
once Wave 1 closes; until then, please coordinate changes through
the existing ADRs and the `Issues/open/` queue.

For now, the basic expectations are:

1. Match the existing namespace layout (`Elrise\Finance\Bundle\Money\…`).
2. Run `composer test`, `composer stan`, and `composer cs` locally
   before opening a pull request.
3. Keep pull requests scoped to one logical change and one issue.
4. New public contracts belong under `src/Contract/`.
5. Concrete value objects live under `src/Decimal/`, `src/Currency/`,
   and `src/Exception/` as defined by the ADRs in `docs/adr/`.

Detailed contributor documentation will be expanded in a later
wave.