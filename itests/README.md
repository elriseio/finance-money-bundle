# finance-money-bundle itests/ — operator-local dev runtime

The `itests/` directory ships the **operator-local PHP runtime** for
finance-money-bundle. The pattern is adapted from sibling Elrise
bundles (see `dbal-manager/itests/`, `entity_updater_bundle/itests/`,
`doctrine-shard-manager-bundle/itests/`).

The directory is **not** about integration tests in the DE-008 sense
(itests/ as the test directory layout, owned by DE-008 / Wave 2).
The Wave 1 dev runtime is intentionally shipped here to centralize
the PHP+bcmath toolchain in the same `itests/` tree that Wave 2 will
re-use for actual integration scenarios.

## Components

| File | Purpose |
|---|---|
| `Dockerfile` | `php:8.3-cli-bookworm` + `ext-bcmath` + composer |
| `docker-compose.yml` | Single `php` service, bind-mount the repo |
| `bin/dev-up.sh` | Build the image and confirm `ext-bcmath` is loaded |
| `bin/dev-run.sh` | Run an arbitrary command inside the container |

## Quick start

```bash
# Build the image and confirm BCMath is loaded (one-time)
itests/bin/dev-up.sh

# Run the test / static-analysis / coding-standard suites
itests/bin/dev-run.sh composer test -- --testsuite=Unit
itests/bin/dev-run.sh composer test -- --testsuite=Property
itests/bin/dev-run.sh composer stan
itests/bin/dev-run.sh composer cs

# Open an interactive shell inside the container
itests/bin/dev-run.sh bash
```

## Why the runtime lives in itests/

The name `itests/` predates the Wave-2 integration-test layout (DE-008).
Reusing the directory keeps the operator tooling grouped under one
tree and avoids `docker/` vs `itests/` naming drift across bundles.

## See also

- `docs/adr/0011-integration-load-testing-pipeline.md` — the Wave 2
  pipeline that re-uses this runtime.
- `Issues/open/developer/DE-008_itests_directory_layout_and_readme.md`
  — the formal directory layout that Wave 1 already conforms to.
