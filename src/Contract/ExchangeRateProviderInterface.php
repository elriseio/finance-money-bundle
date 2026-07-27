<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Contract;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;

/**
 * Public contract of an exchange-rate provider.
 *
 * A provider returns a multiplicative rate `r` such that
 * `Money::convert($provider)` multiplies the receiver by `r` and
 * quantises the result to the target currency's scale. Implementations
 * MUST return `null` when the pair is unknown, unavailable, or
 * otherwise unservable; `Money::convert()` translates that `null` into
 * `ExchangeRateUnavailableException` (DE-004).
 *
 * Implementations are expected to be immutable and free of hidden
 * I/O on the monetary hot path; caching, multi-source aggregation,
 * and rate freshness checks belong to the Wave 2 port (ADR-0006)
 * and are NOT this contract's concern.
 */
interface ExchangeRateProviderInterface
{
    /**
     * @return Decimal|null the multiplier for `$from -> $to` at `$at`,
     *                       or `null` when the rate is unavailable.
     */
    public function getRate(Currency $from, Currency $to, DateTimeImmutable $at): ?Decimal;
}
