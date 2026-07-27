#!/usr/bin/env bash
# Bring up the operator-local PHP+bcmath container for finance-money-bundle.
# Pattern adapted from dbal-manager/itests/bin/itests-up.sh but without
# the DB service because Wave 1 has no integration tests.

set -euo pipefail

COMPOSE_FILE="$(dirname "$0")/../docker-compose.yml"
PROJECT_ROOT="$(cd "$(dirname "$0")/../.." && pwd)"

cd "$PROJECT_ROOT/itests"

if ! command -v docker >/dev/null 2>&1; then
    echo "docker is required to run the itests PHP+bcmath stack" >&2
    exit 1
fi

docker compose -f "$COMPOSE_FILE" build
docker compose -f "$COMPOSE_FILE" run --rm php php -m | grep -q bcmath
echo "finance-money-bundle-php:dev ready (ext-bcmath available)"
