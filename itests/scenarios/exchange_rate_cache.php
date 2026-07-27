<?php

declare(strict_types=1);

/**
 * CLI entry point for the `exchange_rate_cache` scenario (DE-011).
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use Elrise\Finance\Bundle\Money\Itests\scenarios\ExchangeRateCacheScenario;

exit(ExchangeRateCacheScenario::main($argv));
