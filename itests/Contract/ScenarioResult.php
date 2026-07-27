<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\Contract;

/**
 * Typed result returned by a scenario after one run.
 *
 * The shape is the in-process projection of the metrics collector's
 * (DE-012) canonical envelope. The collector wraps a `ScenarioResult`
 * with envelope-level metadata (run_id, scenario, worker_model,
 * started_at, finished_at, scenario_result) — the field set here is
 * the scenario-internal slice the collector consumes via
 * {@see self::toArray()}.
 *
 * The metrics payload is intentionally free-form so each scenario
 * can surface its own per-op counts and percentile latencies. The
 * hard invariant is `metrics` MUST NOT carry raw money amounts;
 * the no-raw-money guard test in `tests/Contract/Itests/` enforces
 * this for every scenario implementation.
 */
final readonly class ScenarioResult
{
    /**
     * @param array<string, mixed> $metrics
     */
    public function __construct(
        public int $operations,
        public int $errors,
        public int $durationNs,
        public int $peakRssBytes,
        public int $memoryGrowthBytes,
        public int $gcRuns,
        public array $metrics,
    ) {
    }

    /**
     * Stable array projection of the result, with snake_case keys
     * matching the canonical envelope field naming. The metrics
     * collector (DE-012) merges this projection into the envelope
     * under the `scenario_result` sub-object.
     *
     * @return array{
     *     operations: int,
     *     errors: int,
     *     duration_ns: int,
     *     peak_rss_bytes: int,
     *     memory_growth_bytes: int,
     *     gc_runs: int,
     *     metrics: array<string, mixed>
     * }
     */
    public function toArray(): array
    {
        return [
            'operations' => $this->operations,
            'errors' => $this->errors,
            'duration_ns' => $this->durationNs,
            'peak_rss_bytes' => $this->peakRssBytes,
            'memory_growth_bytes' => $this->memoryGrowthBytes,
            'gc_runs' => $this->gcRuns,
            'metrics' => $this->metrics,
        ];
    }
}
