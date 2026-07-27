<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\Fixtures;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use Elrise\Finance\Bundle\Money\Money;
use Elrise\Finance\Bundle\Money\ValueObject\ConversionResult;

/**
 * Tiny in-memory cache decorator for an inner
 * {@see ExchangeRateProviderInterface}. Used by the
 * `exchange_rate_cache` scenario (DE-011) to exercise hit / miss /
 * eviction paths against a stub provider without depending on
 * Symfony's PSR-16 cache adapter or the Wave 2 HTTP port (ADR-0006).
 *
 * The cache stores up to `$maxEntries` (FIFO eviction). The
 * `hits()`, `misses()`, `evictions()`, and `cacheSize()` getters
 * let the scenario surface its counters in the JSON envelope.
 * Replacing this decorator with a PSR-16 backed implementation is
 * a one-line change; the public surface (cache decorators
 * delegate `getRate()` to the inner provider transparently) is
 * preserved.
 */
final class CachedExchangeRateProvider implements ExchangeRateProviderInterface
{
    /** @var array<string, Decimal> */
    private array $cache = [];

    private int $hits = 0;

    private int $misses = 0;

    private int $evictions = 0;

    public function __construct(
        private readonly ExchangeRateProviderInterface $inner,
        private readonly int $maxEntries = 1_024,
    ) {
    }

    public function getRate(Currency $from, Currency $to, DateTimeImmutable $at): ?Decimal
    {
        $key = $from->code() . '/' . $to->code();

        if (array_key_exists($key, $this->cache)) {
            ++$this->hits;

            return $this->cache[$key];
        }

        ++$this->misses;

        $rate = $this->inner->getRate($from, $to, $at);
        if ($rate === null) {
            return null;
        }

        if (count($this->cache) >= $this->maxEntries) {
            array_shift($this->cache);
            ++$this->evictions;
        }

        $this->cache[$key] = $rate;

        return $rate;
    }

    public function rateWithMetadata(Currency $from, Currency $to, DateTimeImmutable $at): ConversionResult
    {
        $rate = $this->getRate($from, $to, $at);
        $rateString = $rate?->canonicalString() ?? '';

        return new ConversionResult(Money::zero($from), Money::zero($from), $rateString, $this->inner::class, $at);
    }

    public function hits(): int
    {
        return $this->hits;
    }

    public function misses(): int
    {
        return $this->misses;
    }

    public function evictions(): int
    {
        return $this->evictions;
    }

    public function cacheSize(): int
    {
        return count($this->cache);
    }
}
