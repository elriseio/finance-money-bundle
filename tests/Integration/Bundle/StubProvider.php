<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Integration\Bundle;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;

/**
 * Stub exchange-rate provider for the DI integration test.
 * Returns a fixed rate; the test asserts the alias wiring,
 * not the rate content.
 */
final class StubProvider implements ExchangeRateProviderInterface
{
    public function __construct(private readonly Decimal $rate)
    {
    }

    public function getRate(Currency $from, Currency $to, DateTimeImmutable $at): Decimal
    {
        return $this->rate;
    }

    public function rateWithMetadata(Currency $from, Currency $to, DateTimeImmutable $at): \Elrise\Finance\Bundle\Money\ValueObject\ConversionResult
    {
        return new \Elrise\Finance\Bundle\Money\ValueObject\ConversionResult(
            \Elrise\Finance\Bundle\Money\Money::zero($from),
            \Elrise\Finance\Bundle\Money\Money::zero($from),
            $this->rate->canonicalString(),
            self::class,
            $at,
        );
    }
}
