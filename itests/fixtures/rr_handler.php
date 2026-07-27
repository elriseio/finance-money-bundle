<?php

declare(strict_types=1);

/**
 * RoadRunner request handler stub for the parallel runner's
 * Roadrunner worker-model (DE-013). The handler exec's the
 * `cli-loop` command line for the supplied scenario script,
 * exactly mirroring what `parallel.php` does for the cli-loop
 * worker model.
 *
 * This file is intentionally minimal: the bundle's load-testing
 * surface does not exercise RoadRunner's request routing, only
 * the long-running-worker shape. The future HTTP probe lands
 * against this handler without rewriting the parallel runner.
 *
 * Note: this handler is referenced by `rr-config.php`; RoadRunner
 * will only resolve it when the `rr` binary is installed on the
 * operator's PATH. When `rr` is missing the parallel runner
 * records `note: roadrunner binary not present; falling back to
 * cli-loop` and uses the cli-loop command line instead.
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioContext;
use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioResult;
use Elrise\Finance\Bundle\Money\Itests\Fixtures\WorkloadShape;
use Elrise\Finance\Bundle\Money\Itests\Runner\EnvelopeGuard;
use Elrise\Finance\Bundle\Money\Itests\Runner\MetricsCollector;
use Elrise\Finance\Bundle\Money\Itests\scenarios\DecimalArithmeticScenario;
use Elrise\Finance\Bundle\Money\Itests\scenarios\CurrencyConversionScenario;
use Elrise\Finance\Bundle\Money\Itests\scenarios\FundConverterScenario;
use Elrise\Finance\Bundle\Money\Itests\scenarios\ExchangeRateCacheScenario;

// Default to decimal_arithmetic; the parallel runner passes
// scenario through the standard cli CLI args.
$scenarioName = getenv('PARALLEL_SCENARIO') ?: 'decimal_arithmetic';
$shape = getenv('PARALLEL_SHAPE') ?: 'smoke';
$seed = getenv('PARALLEL_SEED') ?: null;

$scenario = match ($scenarioName) {
    'decimal_arithmetic' => new DecimalArithmeticScenario(),
    'currency_conversion' => new CurrencyConversionScenario(),
    'fund_converter' => new FundConverterScenario(),
    'exchange_rate_cache' => new ExchangeRateCacheScenario(),
    default => throw new \InvalidArgumentException(sprintf('Unknown scenario: %s', $scenarioName)),
};

$workloadShape = match ($shape) {
    'default' => WorkloadShape::default(),
    'smoke' => WorkloadShape::smoke(),
    default => throw new \InvalidArgumentException(sprintf('Unknown shape: %s', $shape)),
};

$context = new ScenarioContext($workloadShape, $seed, $_ENV);
$result = $scenario->run($context);
$envelope = MetricsCollector::buildEnvelope($scenarioName, 'roadrunner', $result);
EnvelopeGuard::assertNoAmounts($envelope);
echo json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
