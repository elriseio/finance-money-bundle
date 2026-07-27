<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Money\Support;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use Elrise\Finance\Bundle\Money\Money;
use Elrise\Finance\Bundle\Money\ValueObject\ConversionResult;

/**
 * Test double that captures the timestamp passed to
 * {@see ExchangeRateProviderInterface::getRate()} for assertion.
 *
 * Used by `ConvertTest` to verify that `Money::convert()` either
 * forwards the caller-supplied `?DateTimeImmutable` or defaults to
 * `now()` when the caller omits it.
 *
 * The constructor takes an explicit `Decimal|null` rate: `null`
 * makes the provider return `null` (triggering
 * `ExchangeRateUnavailableException` in production code); a
 * non-null `Decimal` is returned for every pair.
 */
final class CapturingExchangeRateProvider implements ExchangeRateProviderInterface
{
    public ?DateTimeImmutable $lastAt = null;

    public function __construct(private readonly ?Decimal $rate)
    {
    }

    public function getRate(Currency $from, Currency $to, DateTimeImmutable $at): ?Decimal
    {
        unset($from, $to);
        $this->lastAt = $at;

        return $this->rate;
    }

    public function rateWithMetadata(Currency $from, Currency $to, DateTimeImmutable $at): ConversionResult
    {
        $rate = $this->getRate($from, $to, $at);
        $this->lastAt = $at;

        return new ConversionResult(Money::zero($from), Money::zero($from), $rate?->canonicalString() ?? '', null, $at);
    }
}
