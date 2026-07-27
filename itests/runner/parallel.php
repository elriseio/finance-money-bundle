<?php

declare(strict_types=1);

/**
 * CLI entry point for the parallel runner (DE-013).
 *
 * Usage:
 *   php itests/runner/parallel.php --scenario <name>
 *       --worker-model <fpm|cli-loop|roadrunner>
 *       --workers <N> [--concurrency <N>]
 *       --shape <default|smoke> [--seed <HEX>]
 *       [--report <PATH>]
 *
 * The runner spawns `--workers` scenario processes via `proc_open`,
 * reaps them in `--concurrency`-sized batches, validates every
 * envelope through {@see \Elrise\Finance\Bundle\Money\Itests\Runner\EnvelopeGuard::assertNoAmounts()},
 * and writes the per-worker envelopes to `--report PATH` in NDJSON
 * format (one line per worker). A roll-up envelope with
 * `ops_per_sec = sum(worker_ops) / max(worker_duration_s)` and
 * `latency_ms.p99 = max(worker_p99_ms)` is appended at the end.
 *
 * Exit codes:
 *   0  every worker exited 0 and every envelope passes the guard
 *   2  CLI argument error (unknown scenario, worker-model, etc.)
 *   3  proc_open failure for one of the workers
 *   4  EnvelopeGuard violation (a worker envelope leaked a raw
 *      money amount or otherwise violated the contract)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioContext;
use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioResult;
use Elrise\Finance\Bundle\Money\Itests\Fixtures\WorkloadShape;
use Elrise\Finance\Bundle\Money\Itests\Runner\EnvelopeGuard;
use Elrise\Finance\Bundle\Money\Itests\Runner\EnvelopeGuardException;
use Elrise\Finance\Bundle\Money\Itests\Runner\MetricsCollector;
use Elrise\Finance\Bundle\Money\Itests\Runner\WorkerModel;

const VALID_SCENARIOS = [
    'decimal_arithmetic',
    'currency_conversion',
    'fund_converter',
    'exchange_rate_cache',
];

$opts = getopt('', [
    'scenario:',
    'worker-model:',
    'workers:',
    'concurrency:',
    'shape:',
    'seed:',
    'report:',
]);

$scenarioName = (string) ($opts['scenario'] ?? '');
if (!in_array($scenarioName, VALID_SCENARIOS, true)) {
    fwrite(STDERR, sprintf("parallel: invalid --scenario '%s'; must be one of: %s\n", $scenarioName, implode(', ', VALID_SCENARIOS)));
    exit(2);
}

$workerModelName = (string) ($opts['worker-model'] ?? 'cli-loop');
$workerModel = WorkerModel::tryFrom($workerModelName);
if ($workerModel === null) {
    fwrite(STDERR, sprintf("parallel: invalid --worker-model '%s'; must be one of: fpm, cli-loop, roadrunner\n", $workerModelName));
    exit(2);
}

$workers = (int) ($opts['workers'] ?? 1);
if ($workers < 1) {
    fwrite(STDERR, "parallel: --workers must be >= 1\n");
    exit(2);
}

$concurrency = isset($opts['concurrency']) ? (int) $opts['concurrency'] : $workers;
if ($concurrency < 1) {
    fwrite(STDERR, "parallel: --concurrency must be >= 1\n");
    exit(2);
}

$shape = (string) ($opts['shape'] ?? 'smoke');
if ($shape !== 'smoke' && $shape !== 'default') {
    fwrite(STDERR, "parallel: invalid --shape; must be 'default' or 'smoke'\n");
    exit(2);
}

$seed = isset($opts['seed']) ? (string) $opts['seed'] : null;

$reportPath = isset($opts['report']) ? (string) $opts['report'] : null;
if ($reportPath !== null) {
    $reportDir = dirname($reportPath);
    if (!is_dir($reportDir)) {
        @mkdir($reportDir, 0o755, true);
    }
    file_put_contents($reportPath, '');
}

// Build the inner scenario command.
$scenarioScript = sprintf('%s/../scenarios/%s.php', __DIR__, $scenarioName);
if (!is_file($scenarioScript)) {
    fwrite(STDERR, sprintf("parallel: scenario script not found at %s\n", $scenarioScript));
    exit(2);
}

$scenarioArgs = [$scenarioScript, '--shape', $shape];
if ($seed !== null) {
    $scenarioArgs[] = '--seed';
    $scenarioArgs[] = $seed;
}

// Pick the worker-model prefix; fall back from roadrunner to
// cli-loop if the rr binary is missing.
$effectiveModel = $workerModel;
$fallbackNote = null;
if ($workerModel === WorkerModel::Roadrunner && !$workerModel->isAvailable()) {
    $effectiveModel = WorkerModel::CliLoop;
    $fallbackNote = 'roadrunner binary not present; falling back to cli-loop';
}

$prefix = $effectiveModel->bootCommand();
$fullCommand = array_merge($prefix, $scenarioArgs);

// Spawn workers in --concurrency-sized batches.
$envelopes = [];
$runningProcs = [];
$runningPipes = [];

function reapOne(array &$procs, array &$pipes, array &$envelopes, int $i, string $scenarioName, string $workerModelValue, array $extraNotes): bool
{
    if ($procs === []) {
        return false;
    }
    $proc = array_shift($procs);
    $procPipes = array_shift($pipes);
    $stdout = stream_get_contents($procPipes[1]);
    fclose($procPipes[1]);
    fclose($procPipes[2]);
    fclose($procPipes[0]);
    $exitCode = proc_close($proc);
    if ($exitCode !== 0) {
        fwrite(STDERR, sprintf("parallel: worker %d exited %d\n", $i, $exitCode));
        return false;
    }
    $line = trim((string) $stdout);
    if ($line === '') {
        fwrite(STDERR, sprintf("parallel: worker %d produced no output\n", $i));
        return false;
    }
    try {
        $scenarioLine = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    } catch (\JsonException $e) {
        fwrite(STDERR, sprintf("parallel: worker %d produced invalid JSON: %s\n", $i, $e->getMessage()));
        return false;
    }
    if (!is_array($scenarioLine)) {
        fwrite(STDERR, sprintf("parallel: worker %d envelope is not an array\n", $i));
        return false;
    }

    // Build the canonical envelope from the scenario's raw JSON
    // line: convert the {name, operations, errors, duration_ns,
    // ops_per_sec, metrics} shape into a ScenarioResult, then
    // call MetricsCollector::buildEnvelope.
    $result = new ScenarioResult(
        (int) ($scenarioLine['operations'] ?? 0),
        (int) ($scenarioLine['errors'] ?? 0),
        (int) ($scenarioLine['duration_ns'] ?? 0),
        0, // peak RSS is captured by the scenario's runner, not exposed via the simple JSON line
        0,
        0,
        is_array($scenarioLine['metrics'] ?? null) ? $scenarioLine['metrics'] : [],
    );
    $envelope = MetricsCollector::buildEnvelope($scenarioName, $workerModelValue, $result, [
        'notes' => $extraNotes,
    ]);
    try {
        EnvelopeGuard::assertNoAmounts($envelope);
    } catch (EnvelopeGuardException $e) {
        fwrite(STDERR, sprintf("parallel: worker %d envelope guard violation: %s\n", $i, $e->getMessage()));
        return false;
    }
    $envelopes[] = $envelope;
    return true;
}

$ok = true;
$extraNotes = [];
if ($fallbackNote !== null) {
    $extraNotes[] = $fallbackNote;
}

for ($i = 0; $i < $workers; ++$i) {
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($fullCommand, $descriptors, $procPipes);
    if (!is_resource($proc)) {
        fwrite(STDERR, sprintf("parallel: proc_open failed for worker %d\n", $i));
        $ok = false;
        break;
    }
    $runningProcs[] = $proc;
    $runningPipes[] = $procPipes;

    // If at concurrency limit, reap the oldest worker.
    if (count($runningProcs) >= $concurrency) {
        if (!reapOne($runningProcs, $runningPipes, $envelopes, $i - count($runningProcs) + 1, $scenarioName, $effectiveModel->value, $extraNotes)) {
            $ok = false;
        }
    }
}

// Reap remaining workers.
$idx = $workers - count($runningProcs);
while ($runningProcs !== []) {
    if (!reapOne($runningProcs, $runningPipes, $envelopes, $idx, $scenarioName, $effectiveModel->value, $extraNotes)) {
        $ok = false;
    }
    ++$idx;
}

// Write NDJSON.
if ($reportPath !== null && $envelopes !== []) {
    foreach ($envelopes as $env) {
        file_put_contents(
            $reportPath,
            json_encode($env, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n",
            FILE_APPEND,
        );
    }
    $rollup = buildRollup($envelopes);
    file_put_contents(
        $reportPath,
        json_encode($rollup, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n",
        FILE_APPEND,
    );
}

exit($ok && $envelopes !== [] ? 0 : 4);

/**
 * @param list<array<string, mixed>> $envelopes
 *
 * @return array<string, mixed>
 */
function buildRollup(array $envelopes): array
{
    $totalOps = 0;
    $maxDurationS = 0.0;
    $maxP99 = null;
    $scenarios = [];
    $workerModels = [];

    foreach ($envelopes as $env) {
        $totalOps += (int) ($env['scenario_result']['operations'] ?? 0);
        $maxDurationS = max($maxDurationS, (float) ($env['duration_s'] ?? 0.0));
        $scenarios[] = (string) ($env['scenario'] ?? '');
        $workerModels[] = (string) ($env['worker_model'] ?? '');
        $p99 = $env['latency_ms']['p99_ms'] ?? null;
        if (is_float($p99) || is_int($p99)) {
            $maxP99 = $maxP99 === null ? (float) $p99 : max($maxP99, (float) $p99);
        }
    }

    $opsPerSec = $maxDurationS > 0 ? round($totalOps / $maxDurationS, 3) : 0.0;

    return [
        'envelope_version' => 1,
        'run_id' => bin2hex(random_bytes(8)),
        'scenario' => implode(',', array_values(array_unique(array_filter($scenarios)))),
        'worker_model' => implode(',', array_values(array_unique(array_filter($workerModels)))),
        'started_at' => gmdate('Y-m-d\TH:i:s'),
        'finished_at' => gmdate('Y-m-d\TH:i:s'),
        'duration_s' => round($maxDurationS, 3),
        'ops_per_sec' => $opsPerSec,
        'peak_rss_bytes' => array_sum(array_map(static fn (array $e): int => (int) ($e['peak_rss_bytes'] ?? 0), $envelopes)),
        'memory_growth_bytes' => array_sum(array_map(static fn (array $e): int => (int) ($e['memory_growth_bytes'] ?? 0), $envelopes)),
        'gc_runs' => array_sum(array_map(static fn (array $e): int => (int) ($e['gc_runs'] ?? 0), $envelopes)),
        'latency_ms' => ['p50_ms' => null, 'p95_ms' => null, 'p99_ms' => $maxP99, 'samples' => count($envelopes)],
        'scenario_result' => ['operations' => $totalOps, 'errors' => 0, 'duration_ns' => (int) round($maxDurationS * 1e9), 'peak_rss_bytes' => 0, 'memory_growth_bytes' => 0, 'gc_runs' => 0, 'metrics' => []],
        'notes' => ['rollup of ' . count($envelopes) . ' worker envelopes'],
        'errors' => 0,
    ];
}
