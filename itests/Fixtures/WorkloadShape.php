<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\Fixtures;

/**
 * Readonly DTO describing one scenario's workload shape.
 *
 * The four fields capture everything DE-010..DE-013 need to plan a
 * run:
 *
 *   - `operations`   — total number of monetary operations to drive
 *                      in the scenario body;
 *   - `chunkSize`    — batch size used by the chunked-progression
 *                      loop (`for ($i = 0; $i < $n; $i += $chunk)`);
 *   - `currencyCount` — number of distinct currencies the scenario
 *                      cycles through;
 *   - `warmup`       — whether the scenario should execute an
 *                      untimed warmup phase before measurement starts
 *                      (warmup amortises class-load and opcache JIT
 *                      effects out of the recorded duration).
 *
 * The DTO is intentionally minimal — the metrics collector
 * (DE-012) and parallel runner (DE-013) compose the same instance
 * with their own runtime knobs; this class is the common-shape
 * anchor that every scenario shares.
 */
final readonly class WorkloadShape
{
    public function __construct(
        public int $operations,
        public int $chunkSize,
        public int $currencyCount,
        public bool $warmup,
    ) {
    }

    /**
     * Canonical CI / local-dev workload: 1000 operations in chunks of
     * 100, five currencies, with warmup. This is the shape the
     * developer uses to validate a scenario in the same form that
     * will later run in the smoke gate.
     */
    public static function default(): self
    {
        return new self(
            operations: 1000,
            chunkSize: 100,
            currencyCount: 5,
            warmup: true,
        );
    }

    /**
     * Compact shape for the CI smoke gate (DE-014): 100 operations
     * in chunks of 10, three currencies, no warmup. Smoke runs
     * complete in a few seconds and exercise every code path the
     * larger `default()` shape covers, without the per-process
     * overhead of an explicit warmup loop.
     */
    public static function smoke(): self
    {
        return new self(
            operations: 100,
            chunkSize: 10,
            currencyCount: 3,
            warmup: false,
        );
    }
}
