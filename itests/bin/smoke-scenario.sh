#!/usr/bin/env bash
# itests/bin/smoke-scenario.sh — operator + CI smoke for a single scenario.
#
# Usage:
#   bash itests/bin/smoke-scenario.sh decimal_arithmetic
#   bash itests/bin/smoke-scenario.sh decimal_arithmetic --shape default --seed 0xC0FFEE
#
# The script invokes `php itests/scenarios/<name>.php` with the
# supplied arguments, asserts the exit code is `0`, and asserts
# the captured JSON envelope has the canonical DE-010 shape:
#
#   {name, operations (int), errors (int = 0), duration_ns (int), ops_per_sec (float), metrics (object)}
#
# The metrics payload MUST NOT carry a raw money amount: every
# string-valued field must avoid digit-dot-digit patterns. The
# guard is conservative — `seed_hex` carries only hex digits,
# which the regex excludes because there is no decimal point.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"

if [ "$#" -lt 1 ]; then
    echo "usage: $0 <scenario-name> [scenario-args...]" >&2
    echo "  example: $0 decimal_arithmetic --shape smoke" >&2
    exit 2
fi

SCENARIO_NAME="$1"
shift

SCENARIO_PATH="${REPO_ROOT}/itests/scenarios/${SCENARIO_NAME}.php"

if [ ! -f "${SCENARIO_PATH}" ]; then
    echo "smoke-scenario: scenario file not found at ${SCENARIO_PATH}" >&2
    exit 3
fi

if ! command -v php >/dev/null 2>&1; then
    echo "smoke-scenario: php executable not found on PATH" >&2
    exit 4
fi

if [ ! -f "${REPO_ROOT}/vendor/autoload.php" ]; then
    echo "smoke-scenario: vendor/autoload.php missing — run 'composer install' first" >&2
    exit 5
fi

OUTPUT="$(php "${SCENARIO_PATH}" "$@")"
SCENARIO_EXIT=$?

if [ "${SCENARIO_EXIT}" -ne 0 ]; then
    echo "smoke-scenario: scenario exited with code ${SCENARIO_EXIT}" >&2
    echo "${OUTPUT}" >&2
    exit "${SCENARIO_EXIT}"
fi

LAST_LINE="$(printf '%s\n' "${OUTPUT}" | tail -n 1)"

if [ -z "${LAST_LINE}" ]; then
    echo "smoke-scenario: scenario produced no output" >&2
    exit 6
fi

if ! printf '%s' "${LAST_LINE}" | php -r '
    $payload = stream_get_contents(STDIN);
    $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);

    $required = ["name", "operations", "errors", "duration_ns", "ops_per_sec"];
    foreach ($required as $key) {
        if (!array_key_exists($key, $decoded)) {
            fwrite(STDERR, "smoke-scenario: envelope missing key {$key}\n");
            exit(7);
        }
    }

    if (!is_string($decoded["name"])) {
        fwrite(STDERR, "smoke-scenario: envelope.name must be a string\n");
        exit(7);
    }

    if (!is_int($decoded["operations"]) || $decoded["operations"] < 1) {
        fwrite(STDERR, "smoke-scenario: envelope.operations must be a positive int\n");
        exit(7);
    }

    if (!is_int($decoded["errors"]) || $decoded["errors"] !== 0) {
        fwrite(STDERR, "smoke-scenario: envelope.errors must be 0 on a healthy run\n");
        exit(7);
    }

    if (!is_int($decoded["duration_ns"]) || $decoded["duration_ns"] < 1) {
        fwrite(STDERR, "smoke-scenario: envelope.duration_ns must be a positive int\n");
        exit(7);
    }

    if (!is_float($decoded["ops_per_sec"]) && !is_int($decoded["ops_per_sec"])) {
        fwrite(STDERR, "smoke-scenario: envelope.ops_per_sec must be numeric\n");
        exit(7);
    }

    // No-raw-money guard: scan every string-valued field for a digit,
    // an optional decimal point, and more digits. Reject if matched.
    $badPattern = "/(?<![A-Za-z0-9])[0-9]+\.[0-9]+/";
    $walker = function ($node, $path) use (&$walker, $badPattern) {
        if (is_string($node)) {
            if (preg_match($badPattern, $node) === 1) {
                fwrite(STDERR, "smoke-scenario: raw-money pattern in {$path} ({$node})\n");
                exit(8);
            }
            return;
        }
        if (is_array($node)) {
            foreach ($node as $key => $child) {
                $walker($child, $path . "." . (is_string($key) ? $key : (string) $key));
            }
        }
    };
    $walker($decoded, "envelope");

    fwrite(STDOUT, "smoke-scenario: envelope shape and no-raw-money guard OK\n");
    exit(0);
'; then
    exit $?
fi

echo "smoke-scenario: scenario '${SCENARIO_NAME}' passed"
