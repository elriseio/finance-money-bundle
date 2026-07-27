# Components

| Component | Responsibility | Status |
|---|---|---|
| [Money](money.md) | Immutable monetary value and arithmetic boundary | planned |
| [MoneyConverter](money-converter.md) | Conversion service wrapping provider, registry, and clock | done (DE-015) |
| Currency Registry | Currency metadata lookup and registration | planned |
| Decimal Arithmetic | BCMath-backed decimal operations | planned |
| Exchange Rate Port | Provider contract for valuation rates | planned |
| Symfony Adapters | Optional framework integration layer | planned |

Components must remain independently testable. New components require an architecture note and an update to this index.
