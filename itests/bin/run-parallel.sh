#!/usr/bin/env bash
# itests/bin/run-parallel.sh — operator + CI entry point for the
# parallel runner (DE-013).
#
# Usage:
#   bash itests/bin/run-parallel.sh --scenario decimal_arithmetic
#       --worker-model cli-loop --workers 4 --concurrency 4
#       --shape smoke [--seed 0xC0FFEE] [--report PATH]
#
# The script invokes `php itests/runner/parallel.php`, validates
# every line of the resulting NDJSON against the canonical
# envelope (EnvelopeGuard::assertNoAmounts), and prints a
# one-line summary `scenario,worker_model,workers,concurrency,
# ops_per_sec,p99_ms`. Exits 0 on a clean run, non-zero on any
# envelope violation or worker failure.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"

if ! command -v php >/dev/null 2>&1; then
    echo "run-parallel: php executable not found on PATH" >&2
    exit 2
fi

if [ ! -f "${REPO_ROOT}/vendor/autoload.php" ]; then
    echo "run-parallel: vendor/autoload.php missing — run 'composer install' first" >&2
    exit 3
fi

REPORT_PATH="$(mktemp -t itests-parallel.XXXXXX.ndjson)"
trap 'rm -f "${REPORT_PATH}"' EXIT

# Extract --workers and --concurrency from the user's argv
# (supports both `--workers=4` and `--workers 4` forms). The
# values are exported so the summary parser can pick them up
# from the environment without re-parsing the script argv.
WORKERS=0
CONCURRENCY=0
PREV=""
for arg in "$@"; do
    case "$arg" in
        --workers=*)
            WORKERS="${arg#*=}"
            ;;
        --workers)
            # The next loop iteration will read this; we cannot peek
            # forward with for-each, so fall back to the env-capture below.
            ;;
        --concurrency=*)
            CONCURRENCY="${arg#*=}"
            ;;
        --concurrency)
            # Same as --workers; handled by PREV below.
            ;;
        *)
            if [ "$PREV" = "--workers" ] && [[ "$arg" =~ ^[0-9]+$ ]]; then
                WORKERS="$arg"
            elif [ "$PREV" = "--concurrency" ] && [[ "$arg" =~ ^[0-9]+$ ]]; then
                CONCURRENCY="$arg"
            fi
            ;;
    esac
    PREV="$arg"
done
export RUN_PARALLEL_WORKERS="$WORKERS"
export RUN_PARALLEL_CONCURRENCY="$CONCURRENCY"

# Invoke the parallel runner. We do NOT use the `--` separator
# because PHP's getopt() only parses options BEFORE `--`, while
# any token starting with `--` passed as a script arg after `--`
# is treated as a positional and ignored. Passing the script's
# options directly (and using `=` for assignment where needed)
# gives a single, consistent argv layout.
set +e
php "${REPO_ROOT}/itests/runner/parallel.php" "$@" --report "${REPORT_PATH}"
PARALLEL_EXIT=$?
set -e

if [ "${PARALLEL_EXIT}" -ne 0 ]; then
    echo "run-parallel: parallel runner exited ${PARALLEL_EXIT}" >&2
    exit "${PARALLEL_EXIT}"
fi

if [ ! -s "${REPORT_PATH}" ]; then
    echo "run-parallel: NDJSON report is empty" >&2
    exit 4
fi

# Validate every line of the NDJSON via EnvelopeGuard. The
# inline PHP reads each line and runs EnvelopeGuard::assertNoAmounts.
php -r '
    require "'"${REPO_ROOT}"'/vendor/autoload.php";
    use Elrise\Finance\Bundle\Money\Itests\Runner\EnvelopeGuard;
    use Elrise\Finance\Bundle\Money\Itests\Runner\EnvelopeGuardException;
    $file = "'"${REPORT_PATH}"'";
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        fwrite(STDERR, "run-parallel: failed to read NDJSON file\n");
        exit(5);
    }
    foreach ($lines as $i => $line) {
        $envelope = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($envelope)) {
            fwrite(STDERR, sprintf("run-parallel: NDJSON line %d is not an array\n", $i + 1));
            exit(5);
        }
        try {
            EnvelopeGuard::assertNoAmounts($envelope);
        } catch (EnvelopeGuardException $e) {
            fwrite(STDERR, sprintf("run-parallel: NDJSON line %d guard violation: %s\n", $i + 1, $e->getMessage()));
            exit(5);
        }
    }
'

# One-line summary: scenario,worker_model,workers,concurrency,ops_per_sec,p99_ms.
php -r '
    require "'"${REPO_ROOT}"'/vendor/autoload.php";
    $file = "'"${REPORT_PATH}"'";
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $workerEnvelopes = [];
    foreach ($lines as $line) {
        $env = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($env) || !isset($env["peak_rss_bytes"]) || isset($env["rollup"])) {
            continue;
        }
        $workerEnvelopes[] = $env;
    }
    if ($workerEnvelopes === []) {
        exit(0);
    }
    $scenarios = array_values(array_unique(array_map(static fn (array $e): string => (string) ($e["scenario"] ?? ""), $workerEnvelopes)));
    $workerModels = array_values(array_unique(array_map(static fn (array $e): string => (string) ($e["worker_model"] ?? ""), $workerEnvelopes)));
    $args = $_SERVER["argv"];
    $workers = (int) (getenv("RUN_PARALLEL_WORKERS") ?: "0");
    $concurrency = (int) (getenv("RUN_PARALLEL_CONCURRENCY") ?: "0");
    $totalOps = array_sum(array_map(static fn (array $e): int => (int) ($e["scenario_result"]["operations"] ?? 0), $workerEnvelopes));
    $maxDuration = 0.0;
    $maxP99 = 0.0;
    foreach ($workerEnvelopes as $env) {
        $maxDuration = max($maxDuration, (float) ($env["duration_s"] ?? 0.0));
        $p99 = $env["latency_ms"]["p99_ms"] ?? null;
        if ($p99 !== null) {
            $maxP99 = max($maxP99, (float) $p99);
        }
    }
    $opsPerSec = $maxDuration > 0 ? round($totalOps / $maxDuration, 3) : 0.0;
    echo implode(",", [
        implode("+", $scenarios),
        implode("+", $workerModels),
        (string) $workers,
        (string) ($concurrency === 0 ? $workers : $concurrency),
        (string) $opsPerSec,
        (string) $maxP99,
    ]) . PHP_EOL;
'

exit 0
