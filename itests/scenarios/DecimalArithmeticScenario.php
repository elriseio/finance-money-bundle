<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\scenarios;

use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioContext;
use Elrise\Finance\Bundle\Money\Itests\Fixtures\Operands;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use Elrise\Finance\Bundle\Money\Decimal\RoundingMode;

/**
 * First canonical scenario: drives the bundle's
 * `Decimal\Decimal` hot path under load.
 *
 * The scenario loops over `WorkloadShape::$operations` iterations
 * and on each iteration instantiates two operands, calls
 * `plus`, `multipliedBy`, and `quantize(HALF_UP)`, and reads back
 * the canonical string (the read is essential — without it PHP's
 * optimizer may elide the whole chain and the recorded latencies
 * drop to noise).
 *
 * The metrics payload carries per-op call counts and per-op
 * microsecond percentiles (p50/p95/p99). The scenario never
 * surfaces a raw money amount — only the seed hex and aggregated
 * counters. The no-raw-money guard in
 * `tests/Contract/Itests/ScenarioResultTest` enforces this.
 */
final class DecimalArithmeticScenario extends AbstractScenario
{
    public function name(): string
    {
        return 'decimal_arithmetic';
    }

    protected function execute(ScenarioContext $context): array
    {
        $shape = $context->shape();
        $seedHex = $context->seedHex();

        $seed = $seedHex !== null ? (int) hexdec(ltrim($seedHex, '0x')) : Operands::DEFAULT_SEED;
        $engine = new \Random\Engine\Mt19937($seed);

        $operandA = Operands::randomAmount(2, 1_000_000_000, $engine);
        $operandB = Operands::randomAmount(2, 1_000_000_000, $engine);

        $decimalA = Decimal::of($operandA, 2);
        $decimalB = Decimal::of($operandB, 2);

        if ($shape->warmup) {
            $warmupIterations = max(1, intdiv($shape->operations, 10));
            for ($i = 0; $i < $warmupIterations; ++$i) {
                $this->step($decimalA, $decimalB);
            }
        }

        $latencies = [];
        $plusCalls = 0;
        $multipliedByCalls = 0;
        $quantizeCalls = 0;

        for ($i = 0; $i < $shape->operations; ++$i) {
            $start = hrtime(true);
            $this->step($decimalA, $decimalB);
            $latencies[] = hrtime(true) - $start;

            ++$plusCalls;
            ++$multipliedByCalls;
            ++$quantizeCalls;
        }

        $p50 = $this->percentileMicros($latencies, 50);
        $p95 = $this->percentileMicros($latencies, 95);
        $p99 = $this->percentileMicros($latencies, 99);

        return [
            'plus_calls' => $plusCalls,
            'multiplied_by_calls' => $multipliedByCalls,
            'quantize_calls' => $quantizeCalls,
            'latency_p50_us' => $p50,
            'latency_p95_us' => $p95,
            'latency_p99_us' => $p99,
            'seed_hex' => $seedHex ?? sprintf('0x%X', Operands::DEFAULT_SEED),
        ];
    }

    protected function opCount(): int
    {
        return 0;
    }

    private function step(Decimal $a, Decimal $b): string
    {
        $sum = $a->plus($b);
        $product = $sum->multipliedBy($b);
        $quantized = $product->quantize(2, RoundingMode::HALF_UP);

        return $quantized->canonicalString();
    }

    /**
     * @param list<int> $values nanosecond latencies
     */
    private function percentileMicros(array $values, int $percentile): int
    {
        if ($values === []) {
            return 0;
        }

        sort($values);
        $rank = (int) ceil(($percentile / 100) * count($values));
        $rank = max(1, min($rank, count($values)));

        return intdiv($values[$rank - 1], 1_000);
    }
}
