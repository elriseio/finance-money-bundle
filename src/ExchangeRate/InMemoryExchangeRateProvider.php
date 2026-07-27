<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\ExchangeRate;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;

/**
 * In-memory exchange-rate provider used by tests and by host
 * applications that pre-load a static rate sheet at boot time.
 *
 * Rates are stored as a map keyed by `"FROM/TO"` (upper-case ISO
 * alpha-3 codes) with multiplicative `Decimal` values; lookups are
 * O(1) and ignore the timestamp. The Wave 2 port (ADR-0006)
 * supplies the production-grade provider with caching, freshness
 * checks, and multi-source aggregation.
 */
final class InMemoryExchangeRateProvider implements ExchangeRateProviderInterface
{
    /**
     * @param array<string, Decimal> $rates keyed by "FROM/TO" upper-case code pair
     */
    public function __construct(private readonly array $rates)
    {
    }

    public function getRate(Currency $from, Currency $to, DateTimeImmutable $at): ?Decimal
    {
        unset($at);

        $key = $from->code() . '/' . $to->code();

        return $this->rates[$key] ?? null;
    }
}
