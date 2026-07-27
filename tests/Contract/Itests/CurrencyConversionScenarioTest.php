<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Contract\Itests;

use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioContext;
use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioResult;
use Elrise\Finance\Bundle\Money\Itests\Fixtures\WorkloadShape;
use Elrise\Finance\Bundle\Money\Itests\scenarios\CurrencyConversionScenario;
use PHPUnit\Framework\TestCase;

/**
 * Contract test for the `currency_conversion` scenario (DE-011).
 *
 * Locks in: scenario name, conversions / conversions_failed
 * counters, deterministic per-seed op counts, the no-raw-money
 * guard (extended to cover the new scenario), and the
 * percentile-ordering contract (inherited from DE-010).
 */
final class CurrencyConversionScenarioTest extends TestCase
{
    public function testNameIsCurrencyConversion(): void
    {
        $scenario = new CurrencyConversionScenario();

        self::assertSame('currency_conversion', $scenario->name());
    }

    public function testRunProducesSmokeShape(): void
    {
        $scenario = new CurrencyConversionScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), null, []);

        $result = $scenario->run($context);

        self::assertInstanceOf(ScenarioResult::class, $result);
        self::assertSame(100, $result->operations);
        self::assertSame(0, $result->errors);
        self::assertGreaterThan(0, $result->durationNs);
    }

    public function testConversionsAreSuccessfulWithDefaultSeed(): void
    {
        $scenario = new CurrencyConversionScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), '0xC0FFEE', []);

        $metrics = $scenario->run($context)->metrics;

        self::assertSame(100, $metrics['conversions']);
        self::assertSame(0, $metrics['conversions_failed']);
    }

    public function testPairHistogramCoversAtLeastTwoCodes(): void
    {
        $scenario = new CurrencyConversionScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), null, []);

        $metrics = $scenario->run($context)->metrics;

        self::assertGreaterThanOrEqual(2, count($metrics['pair_histogram']));
    }

    public function testMetricsContainRequiredKeys(): void
    {
        $scenario = new CurrencyConversionScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), null, []);

        $metrics = $scenario->run($context)->metrics;

        foreach (['conversions', 'conversions_failed', 'latency_p50_us', 'latency_p95_us', 'latency_p99_us', 'seed_hex', 'pair_histogram'] as $key) {
            self::assertArrayHasKey($key, $metrics);
        }
    }

    public function testScenarioProducesNoRawMoneyAmount(): void
    {
        $scenario = new CurrencyConversionScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), null, []);

        $metrics = $scenario->run($context)->metrics;

        $badPattern = '/(?<![A-Za-z0-9])[0-9]+\.[0-9]+/';
        self::assertNoRawMoneyPattern($metrics, $badPattern);
    }

    public function testSeedHexOverridesDefaultSeed(): void
    {
        $scenario = new CurrencyConversionScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), '0xDEADBEEF', []);

        $metrics = $scenario->run($context)->metrics;

        self::assertSame('0xDEADBEEF', $metrics['seed_hex']);
    }

    /**
     * @param array<string, mixed> $metrics
     */
    private function assertNoRawMoneyPattern(array $metrics, string $badPattern): void
    {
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
