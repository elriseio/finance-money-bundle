<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Contract\Itests;

use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioContext;
use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioResult;
use Elrise\Finance\Bundle\Money\Itests\Fixtures\WorkloadShape;
use Elrise\Finance\Bundle\Money\Itests\scenarios\DecimalArithmeticScenario;
use PHPUnit\Framework\TestCase;

/**
 * Contract test for the `decimal_arithmetic` scenario (DE-010).
 *
 * Locks in the scenario name, the deterministic seed contract,
 * the envelope shape, the no-raw-money guard, and the
 * wall-clock-agnostic op counts.
 */
final class DecimalArithmeticScenarioTest extends TestCase
{
    public function testNameIsDecimalArithmetic(): void
    {
        $scenario = new DecimalArithmeticScenario();

        self::assertSame('decimal_arithmetic', $scenario->name());
    }

    public function testRunProducesScenarioResultWithSmokeShape(): void
    {
        $scenario = new DecimalArithmeticScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), null, []);

        $result = $scenario->run($context);

        self::assertInstanceOf(ScenarioResult::class, $result);
        self::assertSame(100, $result->operations, 'Smoke shape must run exactly 100 operations.');
        self::assertSame(0, $result->errors);
        self::assertGreaterThan(0, $result->durationNs);
    }

    public function testRunProducesScenarioResultWithDefaultShape(): void
    {
        $scenario = new DecimalArithmeticScenario();
        $context = new ScenarioContext(WorkloadShape::default(), null, []);

        $result = $scenario->run($context);

        self::assertSame(1000, $result->operations, 'Default shape must run exactly 1000 operations.');
        self::assertSame(0, $result->errors);
        self::assertGreaterThan(0, $result->durationNs);
    }

    public function testMetricsPayloadContainsRequiredCounters(): void
    {
        $scenario = new DecimalArithmeticScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), null, []);

        $metrics = $scenario->run($context)->metrics;

        self::assertArrayHasKey('plus_calls', $metrics);
        self::assertArrayHasKey('multiplied_by_calls', $metrics);
        self::assertArrayHasKey('quantize_calls', $metrics);
        self::assertArrayHasKey('latency_p50_us', $metrics);
        self::assertArrayHasKey('latency_p95_us', $metrics);
        self::assertArrayHasKey('latency_p99_us', $metrics);
        self::assertArrayHasKey('seed_hex', $metrics);

        self::assertSame(100, $metrics['plus_calls']);
        self::assertSame(100, $metrics['multiplied_by_calls']);
        self::assertSame(100, $metrics['quantize_calls']);
        self::assertSame('0xC0FFEE', $metrics['seed_hex']);
    }

    public function testPercentileOrderingIsP50LeP95LeP99(): void
    {
        $scenario = new DecimalArithmeticScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), null, []);

        $metrics = $scenario->run($context)->metrics;

        self::assertGreaterThanOrEqual($metrics['latency_p95_us'], $metrics['latency_p99_us']);
        self::assertGreaterThanOrEqual($metrics['latency_p50_us'], $metrics['latency_p95_us']);
    }

    public function testScenarioIsDeterministicWithSameSeed(): void
    {
        $scenario = new DecimalArithmeticScenario();

        $first = $scenario->run(new ScenarioContext(WorkloadShape::smoke(), '0xC0FFEE', []))->metrics;
        $second = $scenario->run(new ScenarioContext(WorkloadShape::smoke(), '0xC0FFEE', []))->metrics;

        self::assertSame($first['plus_calls'], $second['plus_calls']);
        self::assertSame($first['multiplied_by_calls'], $second['multiplied_by_calls']);
        self::assertSame($first['quantize_calls'], $second['quantize_calls']);
        self::assertSame($first['seed_hex'], $second['seed_hex']);
    }

    public function testScenarioProducesNoRawMoneyAmountInMetrics(): void
    {
        $scenario = new DecimalArithmeticScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), null, []);

        $metrics = $scenario->run($context)->metrics;

        $badPattern = '/(?<![A-Za-z0-9])[0-9]+\.[0-9]+/';
        foreach ($metrics as $key => $value) {
            if (is_string($value)) {
                self::assertSame(
                    0,
                    preg_match($badPattern, $value),
                    sprintf('Metrics field "%s" must not contain a digit-dot-digit raw-amount pattern (got: %s).', $key, $value),
                );
            }
        }
    }

    public function testSeedHexOverridesDefaultSeedInMetrics(): void
    {
        $scenario = new DecimalArithmeticScenario();
        $context = new ScenarioContext(WorkloadShape::smoke(), '0xDEADBEEF', []);

        $metrics = $scenario->run($context)->metrics;

        self::assertSame('0xDEADBEEF', $metrics['seed_hex']);
    }
}
