<?php

declare(strict_types=1);

/**
 * Composer script entry point for `composer itests:envelope`.
 *
 * Runs the `decimal_arithmetic` scenario with `--shape smoke`,
 * parses the resulting JSON line into a {@see ScenarioResult},
 * builds the canonical envelope via {@see MetricsCollector}, and
 * asserts the envelope passes {@see EnvelopeGuard::assertNoAmounts}.
 *
 * The script is the canonical contract test that DE-014's CI
 * smoke gate reuses.
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioContext;
use Elrise\Finance\Bundle\Money\Itests\Contract\ScenarioResult;
use Elrise\Finance\Bundle\Money\Itests\Fixtures\WorkloadShape;
use Elrise\Finance\Bundle\Money\Itests\Runner\EnvelopeGuard;
use Elrise\Finance\Bundle\Money\Itests\Runner\EnvelopeGuardException;
use Elrise\Finance\Bundle\Money\Itests\Runner\MetricsCollector;
use Elrise\Finance\Bundle\Money\Itests\scenarios\DecimalArithmeticScenario;

$scenarioScript = dirname(__DIR__) . '/scenarios/decimal_arithmetic.php';

if (!is_file($scenarioScript)) {
    fwrite(STDERR, sprintf('itests:envelope: scenario script not found at %s' . PHP_EOL, $scenarioScript));
    exit(2);
}

// 1) Run the scenario.
$scenario = new DecimalArithmeticScenario();
$context = new ScenarioContext(WorkloadShape::smoke(), null, []);
$result = $scenario->run($context);

// 2) Build the canonical envelope.
$envelope = MetricsCollector::buildEnvelope('decimal_arithmetic', 'cli-loop', $result);

// 3) Validate.
try {
    EnvelopeGuard::assertNoAmounts($envelope);
} catch (EnvelopeGuardException $e) {
    fwrite(STDERR, sprintf('itests:envelope: %s' . PHP_EOL, $e->getMessage()));
    exit(3);
}

// 4) Emit the validated envelope on stdout (single JSON line).
echo json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;

exit(0);
