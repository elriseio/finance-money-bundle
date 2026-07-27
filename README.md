# finance-money-bundle/core

Core monetary contracts and value objects for the
[finance-money-bundle](../docs/ROADMAP.md) project.

This package ships the framework-agnostic core (decimal engine,
currency registry, exception taxonomy) plus the Symfony Bundle
integration layer (added in Wave 3 per ADR-0007).

See:

- [Architecture overview](../docs/architecture.md)
- [ADRs](../docs/adr/README.md)
- [Roadmap](../docs/ROADMAP.md)
- [Runbook](../docs/RUNBOOK.md)

## Requirements

- PHP 8.3, 8.4, or 8.5 (PHP 8.2 is not supported by this package)
- `ext-bcmath`
- Composer 2.x

## Installation

```bash
composer install
```

## Quality gates

```bash
composer test   # PHPUnit (Unit / Contract / Property)
composer stan   # PHPStan level 8 + ergebnis rules
composer cs     # PHPCS (PSR-12 base)
composer bench  # phpbench benchmarks
```

## Status

This package is at Wave 1 (bootstrap). The `src/` tree currently
contains placeholder contracts only; concrete value objects and the
decimal engine land in DE-002 through DE-005.

## License

MIT — see [LICENSE](LICENSE).