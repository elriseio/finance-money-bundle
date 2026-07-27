<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\scenarios;

use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioContext;
use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioInterface;
use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioResult;
use Elrise\Finance\Bundle\Money\Itests\Fixtures\WorkloadShape;
use Elrise\Finance\Bundle\Money\Itests\Runner\HighResolutionTimer;
use Elrise\Finance\Bundle\Money\Itests\Runner\ProcessMemoryProbe;

/**
 * Shared base class for every integration load-testing scenario.
 *
 * The base owns the timing, memory, and GC accounting that the
 * metrics collector (DE-012) consumes. Concrete scenarios extend
 * this class and implement two abstract hooks:
 *
 *   - {@see self::execute()} — the scenario body; returns the
 *     free-form `metrics` payload (per-op counts, percentile
 *     latencies, seed hex);
 *   - {@see self::opCount()} — the planned operation count, used
 *     for progress reporting.
 *
 * The base parses the canonical CLI option set
 * (`--shape default|smoke`, `--seed HEX`, `--warmup` / `--no-warmup`,
 * `--ops N`, `--chunk N`, `--currencies N`) via `getopt()`, builds
 * the `ScenarioContext`, runs the scenario, and emits one line of
 * JSON on stdout. The entry-point script (`decimal_arithmetic.php`,
 * `currency_conversion.php`, etc.) is the thin shell that calls
 * `static::main($argv)` for the concrete scenario class.
 */
abstract class AbstractScenario implements ScenarioInterface
{
    final public function run(ScenarioContext $context): ScenarioResult
    {
        $timer = new HighResolutionTimer();
        $memory = new ProcessMemoryProbe();

        $initialGcRuns = $this->gcRuns();
        $initialRss = $memory->currentRssBytes();

        $timer->start();
        $metrics = $this->execute($context);
        $durationNs = $timer->elapsedNanoseconds();

        $peakRss = $memory->peakRssBytes();
        $currentRss = $memory->currentRssBytes();
        $memoryGrowth = max(0, $currentRss - $initialRss);

        $finalGcRuns = $this->gcRuns();
        $gcRuns = max(0, $finalGcRuns - $initialGcRuns);

        return new ScenarioResult(
            operations: $context->shape()->operations,
            errors: 0,
            durationNs: $durationNs,
            peakRssBytes: $peakRss,
            memoryGrowthBytes: $memoryGrowth,
            gcRuns: $gcRuns,
            metrics: $metrics,
        );
    }

    /**
     * @return array<string, mixed>
     */
    abstract protected function execute(ScenarioContext $context): array;

    abstract protected function opCount(): int;

    /**
     * Canonical CLI entry point invoked by the scenario scripts.
     *
     * Parses `--shape`, `--seed`, `--warmup` / `--no-warmup`, and
     * the workload overrides (`--ops`, `--chunk`, `--currencies`).
     * Builds the `ScenarioContext`, runs the scenario once, and
     * prints one line of JSON on stdout with the canonical
     * DE-010 envelope shape.
     *
     * Returns the process exit code (always `0` on a successful
     * run; the script only exits non-zero when the CLI options
     * are malformed).
     */
    public static function main(array $argv): int
    {
        $opts = getopt('', ['shape:', 'seed:', 'warmup', 'no-warmup', 'ops:', 'chunk:', 'currencies:']);

        $shapeName = (string) ($opts['shape'] ?? 'smoke');
        $seedHex = isset($opts['seed']) ? (string) $opts['seed'] : null;
        $warmup = !array_key_exists('no-warmup', $opts) && (array_key_exists('warmup', $opts) || true);

        $baseShape = match ($shapeName) {
            'smoke' => WorkloadShape::smoke(),
            'default' => WorkloadShape::default(),
            default => throw new \InvalidArgumentException(sprintf('Unknown --shape value "%s"; expected "default" or "smoke".', $shapeName)),
        };

        $operations = isset($opts['ops']) ? (int) $opts['ops'] : $baseShape->operations;
        $chunkSize = isset($opts['chunk']) ? (int) $opts['chunk'] : $baseShape->chunkSize;
        $currencyCount = isset($opts['currencies']) ? (int) $opts['currencies'] : $baseShape->currencyCount;

        if ($operations < 1) {
            throw new \InvalidArgumentException('--ops must be >= 1.');
        }
        if ($chunkSize < 1) {
            throw new \InvalidArgumentException('--chunk must be >= 1.');
        }
        if ($currencyCount < 1) {
            throw new \InvalidArgumentException('--currencies must be >= 1.');
        }

        $shape = new WorkloadShape(
            operations: $operations,
            chunkSize: $chunkSize,
            currencyCount: $currencyCount,
            warmup: $warmup,
        );

        /** @var static $instance */
        $instance = new static();
        $context = new ScenarioContext($shape, $seedHex, $_ENV);
        $result = $instance->run($context);

        $envelope = [
            'name' => $instance->name(),
            'operations' => $result->operations,
            'errors' => $result->errors,
            'duration_ns' => $result->durationNs,
            'ops_per_sec' => $result->durationNs > 0 ? ($result->operations / ($result->durationNs / 1_000_000_000)) : 0.0,
            'metrics' => $result->metrics,
        ];

        echo json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";

        return 0;
    }

    private function gcRuns(): int
    {
        $status = gc_status();

        return (int) ($status['runs'] ?? 0);
    }
}
