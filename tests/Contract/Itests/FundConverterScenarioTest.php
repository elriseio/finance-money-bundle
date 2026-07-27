<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Contract\Itests;

use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioContext;
use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioResult;
use Elrise\Finance\Bundle\Money\Itests\Fixtures\WorkloadShape;
use Elrise\Finance\Bundle\Money\Itests\scenarios\FundConverterScenario;
use PHPUnit\Framework\TestCase;

/**
 * Contract test for the `fund_converter` scenario (DE-011).
 */
final class FundConverterScenarioTest extends TestCase
{
    public function testNameIsFundConverter(): void
    {
        $scenario = new FundConverterScenario();

        self::assertSame('fund_converter', $scenario->name());
    }

    public function testRunProducesSmokeShape(): void
    {
        $scenario = new FundConverterScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), null, []);

        $result = $scenario->run($context);

        self::assertInstanceOf(ScenarioResult::class, $result);
        self::assertSame(100, $result->operations);
        self::assertSame(0, $result->errors);
    }

    public function testRoundTripsAreSuccessfulWithDefaultSeed(): void
    {
        $scenario = new FundConverterScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), '0xC0FFEE', []);

        $metrics = $scenario->run($context)->metrics;

        self::assertSame(100, $metrics['round_trips']);
        self::assertSame(0, $metrics['round_trips_failed']);
    }

    public function testMultiplierHistogramCoversAllCanonicalMultipliers(): void
    {
        $scenario = new FundConverterScenario();
        $context = new ScenarioContext(WorkloadShape::default(), null, []);

        $metrics = $scenario->run($context)->metrics;

        $expected = ['1', '10', '100', '1000', '10000', '100000', '1000000', '100000000'];
        foreach ($expected as $multiplier) {
            self::assertArrayHasKey($multiplier, $metrics['multiplier_histogram']);
            self::assertGreaterThan(0, $metrics['multiplier_histogram'][$multiplier], sprintf('Multiplier %s must be exercised at least once in the default shape.', $multiplier));
        }
    }

    public function testMetricsContainRequiredKeys(): void
    {
        $scenario = new FundConverterScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), null, []);

        $metrics = $scenario->run($context)->metrics;

        foreach (['round_trips', 'round_trips_failed', 'latency_p50_us', 'latency_p95_us', 'latency_p99_us', 'seed_hex', 'multiplier_histogram'] as $key) {
            self::assertArrayHasKey($key, $metrics);
        }
    }

    public function testScenarioProducesNoRawMoneyAmount(): void
    {
        $scenario = new FundConverterScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), null, []);

        $metrics = $scenario->run($context)->metrics;

        $badPattern = '/(?<![A-Za-z0-9])[0-9]+\.[0-9]+/';
        $walker = function ($node, string $path) use (&$walker, $badPattern): void {
            if (is_string($node)) {
                self::assertSame(
                    0,
                    preg_match($badPattern, $node),
                    sprintf('Metrics field "%s" must not contain a digit-dot-digit raw-amount pattern (got: %s).', $path, $node),
                );
                return;
            }
            if (is_array($node)) {
                foreach ($node as $key => $child) {
                    $walker($child, $path . '.' . (is_string($key) ? $key : (string) $key));
                }
            }
        };
        $walker($metrics, 'metrics');
    }
}
