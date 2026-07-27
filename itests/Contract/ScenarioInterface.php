<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\Contract;

/**
 * Canonical contract every integration load-testing scenario must
 * satisfy.
 *
 * A scenario is a single, deterministic, JSON-emitting workload
 * driver. The metrics collector (DE-012) wraps a scenario's
 * {@see ScenarioResult} in the canonical envelope; the parallel
 * runner (DE-013) drives N copies of the same scenario through
 * `proc_open`. The four canonical scenarios (DE-010, DE-011) all
 * implement this contract:
 *
 *   - `decimal_arithmetic` (DE-010) — exercises `Decimal\Decimal`
 *     hot paths under load;
 *   - `currency_conversion`, `fund_converter`, `exchange_rate_cache`
 *     (DE-011) — each drives a different bundle hot path;
 *
 * The contract is intentionally narrow: only the scenario name and
 * the typed result. Timing, memory, and GC accounting live in the
 * shared {@see \Elrise\Finance\Bundle\Money\Itests\scenarios\AbstractScenario}
 * base class so every scenario records them identically.
 */
interface ScenarioInterface
{
    /**
     * Canonical scenario name (one of `decimal_arithmetic`,
     * `currency_conversion`, `fund_converter`, `exchange_rate_cache`).
     * The name is the primary key in the metrics collector's JSON
     * envelope and in the operator-friendly run reports.
     */
    public function name(): string;

    /**
     * Drive the scenario once and return the typed result.
     *
     * The result carries the workload shape's operation count, the
     * error count (expected to be `0` on healthy runs), the
     * measured duration, peak RSS, RSS growth, and GC runs. The
     * per-scenario metrics payload is free-form but must NOT
     * contain raw money amounts (the no-raw-money guard test
     * enforces this — see DE-010).
     */
    public function run(ScenarioContext $context): ScenarioResult;
}
