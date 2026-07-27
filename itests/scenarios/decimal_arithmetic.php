<?php

declare(strict_types=1);

/**
 * CLI entry point for the `decimal_arithmetic` scenario (DE-010).
 *
 * Boots the bundle autoloader, instantiates the concrete scenario
 * class, and delegates to `AbstractScenario::main($argv)`. The
 * scenario prints one JSON envelope line on stdout and exits `0`
 * on a healthy run.
 *
 * Usage:
 *   php itests/scenarios/decimal_arithmetic.php --shape smoke
 *   php itests/scenarios/decimal_arithmetic.php --shape default --warmup --seed 0xC0FFEE
 *   php itests/scenarios/decimal_arithmetic.php --shape smoke --ops 500 --chunk 50
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use Elrise\Finance\Bundle\Money\Itests\scenarios\DecimalArithmeticScenario;

exit(DecimalArithmeticScenario::main($argv));
