<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\Contract;

use Elrise\Finance\Bundle\Money\Itests\Fixtures\WorkloadShape;

/**
 * Immutable context a scenario receives when it runs.
 *
 * The context bundles three orthogonal inputs:
 *
 *   - `shape` — the workload shape (operations count, chunk size,
 *     currency count, warmup flag) — drives the per-scenario
 *     loop length;
 *   - `seedHex` — optional hex-string seed for the deterministic
 *     fixtures; when `null` the scenario falls back to its own
 *     default seed;
 *   - `env` — operator-controlled environment overrides (e.g.
 *     `MEMORY_API_RUN_LIVE_DB_TESTS=1`) passed through the run.
 *
 * The class is `final readonly` — once a scenario is in flight,
 * the context cannot mutate. Scenarios that need to derive
 * per-loop values from the seed MUST do so via copies (the
 * `Random\Engine\Mt19937` clone pattern from DE-009).
 */
final readonly class ScenarioContext
{
    /**
     * @param array<string, mixed> $env
     */
    public function __construct(
        private WorkloadShape $shape,
        private ?string $seedHex,
        private array $env,
    ) {
    }

    public function shape(): WorkloadShape
    {
        return $this->shape;
    }

    public function seedHex(): ?string
    {
        return $this->seedHex;
    }

    /**
     * @return array<string, mixed>
     */
    public function env(): array
    {
        return $this->env;
    }
}
