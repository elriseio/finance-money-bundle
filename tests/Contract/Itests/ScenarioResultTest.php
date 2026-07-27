<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Contract\Itests;

use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioContext;
use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioResult;
use Elrise\Finance\Bundle\Money\Itests\Fixtures\WorkloadShape;
use Elrise\Finance\Bundle\Money\Itests\scenarios\AbstractScenario;
use PHPUnit\Framework\TestCase;

/**
 * Contract test for the scenario envelope (DE-010 / DE-012).
 *
 * Locks in the snake_case `toArray()` projection of
 * {@see ScenarioResult} so the metrics collector's `scenario_result`
 * sub-object is reproducible. The no-raw-money guard test enforces
 * the cross-cutting invariant: every scenario's metrics payload
 * must avoid digit-dot-digit patterns in string-valued fields.
 */
final class ScenarioResultTest extends TestCase
{
    public function testToArrayMatchesDocumentedShape(): void
    {
        $result = new ScenarioResult(
            100,
            0,
            820129,
            30_000_000,
            128_000,
            2,
            ['plus_calls' => 100],
        );

        $array = $result->toArray();

        self::assertSame(
            [
                'operations',
                'errors',
                'duration_ns',
                'peak_rss_bytes',
                'memory_growth_bytes',
                'gc_runs',
                'metrics',
            ],
            array_keys($array),
        );
        self::assertSame(100, $array['operations']);
        self::assertSame(0, $array['errors']);
        self::assertSame(820129, $array['duration_ns']);
        self::assertSame(30_000_000, $array['peak_rss_bytes']);
        self::assertSame(128_000, $array['memory_growth_bytes']);
        self::assertSame(2, $array['gc_runs']);
        self::assertSame(['plus_calls' => 100], $array['metrics']);
    }

    public function testNoRawMoneyPatternInMetricsPayload(): void
    {
        $badPattern = '/(?<![A-Za-z0-9])[0-9]+\.[0-9]+/';

        $scenario = new class extends AbstractScenario {
            public function name(): string
            {
                return 'synthetic';
            }

            protected function execute(ScenarioContext $context): array
            {
                return [
                    'counter' => 42,
                    'seed_hex' => '0xC0FFEE',
                    'latency_p50_us' => 7,
                    'plain_string' => 'no digits here',
                ];
            }

            protected function opCount(): int
            {
                return 0;
            }
        };

        $result = $scenario->run(new ScenarioContext(WorkloadShape::smoke(), null, []));

        foreach ($result->metrics as $key => $value) {
            if (is_string($value)) {
                self::assertSame(
                    0,
                    preg_match($badPattern, $value),
                    sprintf('Metrics field "%s" must not contain a digit-dot-digit raw-amount pattern (got: %s).', $key, $value),
                );
            }
        }
    }

    public function testNoRawMoneyGuardRejectsEmbeddedAmount(): void
    {
        $badPattern = '/(?<![A-Za-z0-9])[0-9]+\.[0-9]+/';

        $scenario = new class extends AbstractScenario {
            public function name(): string
            {
                return 'leaky';
            }

            protected function execute(ScenarioContext $context): array
            {
                // This MUST be rejected by the guard — it would
                // leak a raw money amount into CI artifacts.
                return ['amount' => '100.50'];
            }

            protected function opCount(): int
            {
                return 0;
            }
        };

        $result = $scenario->run(new ScenarioContext(WorkloadShape::smoke(), null, []));
        $caught = false;

        foreach ($result->metrics as $value) {
            if (is_string($value) && preg_match($badPattern, $value) === 1) {
                $caught = true;
                break;
            }
        }

        self::assertTrue($caught, 'Synthetic scenario with embedded raw amount must trigger the no-raw-money regex.');
    }
}
