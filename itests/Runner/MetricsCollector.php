<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\Runner;

use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioResult;

/**
 * Metrics collector for the canonical load-test envelope (DE-012).
 *
 * The collector is the contract layer between the scenario
 * scripts (DE-010, DE-011) and the runner (DE-013). It exposes
 * two static helpers:
 *
 *   - {@see self::computePercentiles()} implements the
 *     nearest-rank method from ADR-0011 § Decision, property 6.
 *     Sample list is sorted ascending; for percentile `p` the
 *     returned value is `samples[ceil(p/100 * count) - 1]`.
 *     Empty samples return the documented `p*_ms: null` shape.
 *
 *   - {@see self::buildEnvelope()} wraps a {@see ScenarioResult}
 *     in the canonical envelope:
 *     ```
 *     {
 *       envelope_version: 1,
 *       run_id: string,            // 16 hex chars
 *       scenario: string,
 *       worker_model: string,      // fpm | cli-loop | roadrunner
 *       started_at: string,        // ISO-8601 UTC
 *       finished_at: string,       // ISO-8601 UTC
 *       duration_s: float,         // 3 decimal places
 *       ops_per_sec: float,        // 3 decimal places
 *       peak_rss_bytes: int,
 *       memory_growth_bytes: int,
 *       gc_runs: int,
 *       latency_ms: {p50, p95, p99, samples},
 *       scenario_result: <ScenarioResult::toArray()>,
 *       notes: array<string>,      // free-form, e.g. "opcache disabled"
 *       errors: int,
 *     }
 *     ```
 *
 * The envelope is forward-compatible: new fields MAY be added;
 * existing fields MUST NOT be renamed.
 */
final class MetricsCollector
{
    /**
     * @param list<int> $samples nanosecond latencies
     *
     * @return array{p50_ms: float|null, p95_ms: float|null, p99_ms: float|null, samples: int}
     */
    public static function computePercentiles(array $samples): array
    {
        if ($samples === []) {
            return ['p50_ms' => null, 'p95_ms' => null, 'p99_ms' => null, 'samples' => 0];
        }

        sort($samples);
        $count = count($samples);

        return [
            'p50_ms' => round(self::nanosecondsToMilliseconds($samples[self::nearestRank(50, $count)]), 3),
            'p95_ms' => round(self::nanosecondsToMilliseconds($samples[self::nearestRank(95, $count)]), 3),
            'p99_ms' => round(self::nanosecondsToMilliseconds($samples[self::nearestRank(99, $count)]), 3),
            'samples' => $count,
        ];
    }

    /**
     * @param array<string, mixed> $context the runner-injected context (free-form; supports `latency_samples`, `notes`)
     *
     * @return array<string, mixed>
     */
    public static function buildEnvelope(string $scenario, string $workerModel, ScenarioResult $result, array $context = []): array
    {
        $now = gmdate('Y-m-d\TH:i:s');

        $durationS = $result->durationNs / 1e9;
        $opsPerSec = $durationS > 0 ? ($result->operations / $durationS) : 0.0;

        return [
            'envelope_version' => 1,
            'run_id' => bin2hex(random_bytes(8)),
            'scenario' => $scenario,
            'worker_model' => $workerModel,
            'started_at' => $now,
            'finished_at' => $now,
            'duration_s' => round($durationS, 3),
            'ops_per_sec' => round($opsPerSec, 3),
            'peak_rss_bytes' => $result->peakRssBytes,
            'memory_growth_bytes' => $result->memoryGrowthBytes,
            'gc_runs' => $result->gcRuns,
            'latency_ms' => self::computePercentiles($context['latency_samples'] ?? []),
            'scenario_result' => $result->toArray(),
            'notes' => $context['notes'] ?? [],
            'errors' => $result->errors,
        ];
    }

    private static function nearestRank(int $percentile, int $count): int
    {
        return max(0, min((int) ceil(($percentile / 100) * $count) - 1, $count - 1));
    }

    private static function nanosecondsToMilliseconds(int $ns): float
    {
        return $ns / 1e6;
    }
}
