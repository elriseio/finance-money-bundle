<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Contract\Itests;

use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioContext;
use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioResult;
use Elrise\Finance\Bundle\Money\Itests\Fixtures\WorkloadShape;
use Elrise\Finance\Bundle\Money\Itests\scenarios\ExchangeRateCacheScenario;
use PHPUnit\Framework\TestCase;

/**
 * Contract test for the `exchange_rate_cache` scenario (DE-011).
 *
 * The acceptance invariants are: `hits + misses == operations`
 * and `evictions <= misses`. The first is a strict equality
 * (every `rate()` call produces exactly one cache outcome); the
 * second is a directional bound (cache cannot evict more entries
 * than it has missed into).
 */
final class ExchangeRateCacheScenarioTest extends TestCase
{
    public function testNameIsExchangeRateCache(): void
    {
        $scenario = new ExchangeRateCacheScenario();

        self::assertSame('exchange_rate_cache', $scenario->name());
    }

    public function testRunProducesSmokeShape(): void
    {
        $scenario = new ExchangeRateCacheScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), null, []);

        $result = $scenario->run($context);

        self::assertInstanceOf(ScenarioResult::class, $result);
        self::assertSame(100, $result->operations);
        self::assertSame(0, $result->errors);
    }

    public function testHitsPlusMissesEqualsOperations(): void
    {
        $scenario = new ExchangeRateCacheScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), null, []);

        $result = $scenario->run($context);

        self::assertSame($result->operations, $result->metrics['hits'] + $result->metrics['misses']);
    }

    public function testEvictionsAreNotGreaterThanMisses(): void
    {
        $scenario = new ExchangeRateCacheScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), null, []);

        $metrics = $scenario->run($context)->metrics;

        self::assertLessThanOrEqual($metrics['misses'], $metrics['evictions']);
    }

    public function testMetricsContainRequiredKeys(): void
    {
        $scenario = new ExchangeRateCacheScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), null, []);

        $metrics = $scenario->run($context)->metrics;

        foreach (['hits', 'misses', 'evictions', 'cache_size_final', 'hits_plus_misses', 'evictions_le_misses', 'latency_p50_us', 'latency_p95_us', 'latency_p99_us', 'seed_hex'] as $key) {
            self::assertArrayHasKey($key, $metrics);
        }
    }

    public function testScenarioProducesNoRawMoneyAmount(): void
    {
        $scenario = new ExchangeRateCacheScenario();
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

    public function testSeedHexOverridesDefaultSeed(): void
    {
        $scenario = new ExchangeRateCacheScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), '0xFEEDFACE', []);

        $metrics = $scenario->run($context)->metrics;

        self::assertSame('0xFEEDFACE', $metrics['seed_hex']);
    }
}
