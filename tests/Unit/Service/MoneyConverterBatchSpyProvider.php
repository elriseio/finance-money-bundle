<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Service;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;

/**
 * Capturing rate provider for the `convertAll` / `sum` bulk tests.
 *
 * Records every `at` timestamp passed to
 * {@see self::getRate()} into the shared `\stdClass::value`
 * array (one entry per call). Always returns `1.00` so the bulk
 * conversion can complete without depending on the provider's
 * rate content.
 */
final class MoneyConverterBatchSpyProvider implements ExchangeRateProviderInterface
{
    /** @param \stdClass $observed {value: list<DateTimeImmutable>} */
    public function __construct(private \stdClass $observed)
    {
    }

    public function getRate(Currency $from, Currency $to, DateTimeImmutable $at): Decimal
    {
        $this->observed->value[] = $at;

        return Decimal::of('1.00', 8);
    }
}
