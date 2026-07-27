<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Contract;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use Elrise\Finance\Bundle\Money\ValueObject\ConversionResult;

/**
 * Public contract of an exchange-rate provider.
 *
 * A provider returns a multiplicative rate `r` such that
 * `Money::convert($provider)` multiplies the receiver by `r` and
 * quantises the result to the target currency's scale. Implementations
 * MUST return `null` when the pair is unknown, unavailable, or
 * otherwise unservable; `Money::convert()` translates that `null` into
 * `ExchangeRateUnavailableException`.
 *
 * Implementations are expected to be immutable and free of hidden
 * I/O on the monetary hot path; caching, multi-source aggregation,
 * and rate freshness checks are NOT this contract's concern.
 *
 * Concrete implementations are expected to also implement
 * {@see self::rateWithMetadata()} by composing the
 * {@see \Elrise\Finance\Bundle\Money\ValueObject\ConversionResult}
 * DTO from the rate string + a logical provider name (`source`)
 * + the sampling timestamp. The default
 * {@see \Elrise\Finance\Bundle\Money\ExchangeRate\InMemoryExchangeRateProvider}
 * shipped by the bundle uses `source = null` (it has no provider name).
 */
interface ExchangeRateProviderInterface
{
    /**
     * @return Decimal|null the multiplier for `$from -> $to` at `$at`,
     *                       or `null` when the rate is unavailable.
     */
    public function getRate(Currency $from, Currency $to, DateTimeImmutable $at): ?Decimal;

    /**
     * Return the provider's rate + metadata for the requested pair
     * at the requested timestamp. Implementations typically wrap
     * {@see self::getRate()} with the canonical
     * {@see ConversionResult} DTO and populate `source` + `at` with
     * the provider's logical name and sampling timestamp.
     */
    public function rateWithMetadata(Currency $from, Currency $to, DateTimeImmutable $at): ConversionResult;
}
