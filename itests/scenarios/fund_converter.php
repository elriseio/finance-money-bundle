<?php

declare(strict_types=1);

/**
 * CLI entry point for the `fund_converter` scenario (DE-011).
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use Elrise\Finance\Bundle\Money\Itests\scenarios\FundConverterScenario;

exit(FundConverterScenario::main($argv));
