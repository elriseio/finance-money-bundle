#!/usr/bin/env bash
# Run an arbitrary PHP command inside the operator-local PHP+bcmath container.
# Usage: itests/bin/dev-run.sh composer test
#        itests/bin/dev-run.sh vendor/bin/phpunit --testsuite Unit
#        itests/bin/dev-run.sh bash   # interactive shell
#
# Pattern adapted from dbal-manager/itests/bin/run-scenario.sh; the
# difference is that finance-money-bundle Wave 1 has only unit and
# property tests, so the runner simply forwards argv to the container.

set -euo pipefail

COMPOSE_FILE="$(dirname "$0")/../docker-compose.yml"
PROJECT_ROOT="$(cd "$(dirname "$0")/../.." && pwd)"

cd "$PROJECT_ROOT/itests"

docker compose -f "$COMPOSE_FILE" run --rm php "$@"
