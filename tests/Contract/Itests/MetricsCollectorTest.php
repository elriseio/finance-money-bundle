<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Contract\Itests;

use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioResult;
use Elrise\Finance\Bundle\Money\Itests\Runner\MetricsCollector;
use PHPUnit\Framework\TestCase;

/**
 * Contract test for `MetricsCollector` (DE-012).
 *
 * Locks in the empty-samples shape, the nearest-rank percentile
 * expectation, and the canonical envelope field set.
 */
final class MetricsCollectorTest extends TestCase
{
    public function testComputePercentilesEmptySamples(): void
    {
        self::assertSame(
            ['p50_ms' => null, 'p95_ms' => null, 'p99_ms' => null, 'samples' => 0],
            MetricsCollector::computePercentiles([]),
        );
    }

    public function testComputePercentilesKnownDistribution(): void
    {
        // 100 samples in nanoseconds: 50_000..99_500 (i.e. 50µs..99.5µs).
        $samples = range(50_000, 99_500, 500); // (99500-50000)/500+1 = 100 values

        $percentiles = MetricsCollector::computePercentiles($samples);

        // nearest-rank: ceil(0.5 * 100) = 50 -> samples[49].
        // ceil(0.95 * 100) = 95 -> samples[94].
        // ceil(0.99 * 100) = 99 -> samples[98].
        // Converted to milliseconds: divide by 1e6.
        self::assertSame(100, $percentiles['samples']);
        self::assertEqualsWithDelta(0.075, $percentiles['p50_ms'], 0.001); // 75000 ns / 1e6
        self::assertEqualsWithDelta(0.0975, $percentiles['p95_ms'], 0.001); // 97500 ns / 1e6
        self::assertEqualsWithDelta(0.099, $percentiles['p99_ms'], 0.001); // 99000 ns / 1e6
    }

    public function testComputePercentilesSortsUnsortedInput(): void
    {
        // Same dataset as the previous test, but reversed — the
        // collector must sort internally so the percentile result
        // does not depend on input ordering.
        $samples = array_reverse(range(50_000, 99_500, 500));

        $percentiles = MetricsCollector::computePercentiles($samples);

        self::assertSame(100, $percentiles['samples']);
        self::assertEqualsWithDelta(0.075, $percentiles['p50_ms'], 0.001);
    }

    public function testBuildEnvelopeIncludesRunIdAndTimestamps(): void
    {
        $result = new ScenarioResult(
            100,
            0,
            1_500_000, // 1.5 ms
            30_000_000,
            128_000,
            2,
            ['plus_calls' => 100],
        );

        $envelope = MetricsCollector::buildEnvelope('decimal_arithmetic', 'cli-loop', $result);

        // Documented field set.
        self::assertSame(
            [
                'envelope_version',
                'run_id',
                'scenario',
                'worker_model',
                'started_at',
                'finished_at',
                'duration_s',
                'ops_per_sec',
                'peak_rss_bytes',
                'memory_growth_bytes',
                'gc_runs',
                'latency_ms',
                'scenario_result',
                'notes',
                'errors',
            ],
            array_keys($envelope),
        );

        self::assertSame(1, $envelope['envelope_version']);
        self::assertSame('decimal_arithmetic', $envelope['scenario']);
        self::assertSame('cli-loop', $envelope['worker_model']);
        self::assertIsString($envelope['run_id']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $envelope['run_id']);

        self::assertMatchesRegularExpression(
            '/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}$/',
            $envelope['started_at'],
        );
        self::assertMatchesRegularExpression(
            '/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}$/',
            $envelope['finished_at'],
        );

        self::assertEqualsWithDelta(0.0015, $envelope['duration_s'], 0.0005);
        self::assertGreaterThan(0.0, $envelope['ops_per_sec']);
    }

    public function testBuildEnvelopeWrapsScenarioResult(): void
    {
        $result = new ScenarioResult(
            50,
            0,
            2_000_000,
            28_000_000,
            64_000,
            1,
            ['counter' => 42],
        );

        $envelope = MetricsCollector::buildEnvelope('fund_converter', 'fpm', $result);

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
            array_keys($envelope['scenario_result']),
        );
        self::assertSame(50, $envelope['scenario_result']['operations']);
        self::assertSame(['counter' => 42], $envelope['scenario_result']['metrics']);
    }

    public function testBuildEnvelopeComputesOpsPerSec(): void
    {
        $result = new ScenarioResult(
            1000,
            0,
            2_000_000_000, // 2 seconds
            30_000_000,
            0,
            0,
            [],
        );

        $envelope = MetricsCollector::buildEnvelope('decimal_arithmetic', 'cli-loop', $result);

        self::assertEqualsWithDelta(500.0, $envelope['ops_per_sec'], 0.5);
    }

    public function testBuildEnvelopePassesContextLatencySamplesToPercentiles(): void
    {
        $result = new ScenarioResult(
            100,
            0,
            1_000_000,
            30_000_000,
            0,
            0,
            [],
        );

        $envelope = MetricsCollector::buildEnvelope('decimal_arithmetic', 'cli-loop', $result, [
            'latency_samples' => range(50_000, 99_500, 500),
        ]);

        self::assertSame(100, $envelope['latency_ms']['samples']);
        self::assertEqualsWithDelta(0.075, $envelope['latency_ms']['p50_ms'], 0.001);
    }
}
