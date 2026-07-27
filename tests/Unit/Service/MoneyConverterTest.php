<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Service;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Contract\CurrencyRegistryInterface;
use Elrise\Finance\Bundle\Money\Contract\ExchangeRateProviderInterface;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Currency\CurrencyRegistry;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use Elrise\Finance\Bundle\Money\Exception\CurrencyMismatchException;
use Elrise\Finance\Bundle\Money\Exception\ExchangeRateUnavailableException;
use Elrise\Finance\Bundle\Money\Exception\UnknownCurrencyException;
use Elrise\Finance\Bundle\Money\ExchangeRate\InMemoryExchangeRateProvider;
use Elrise\Finance\Bundle\Money\Money;
use Elrise\Finance\Bundle\Money\Service\MoneyConverter;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for {@see MoneyConverter} (DE-015).
 *
 * Covers: happy-path single conversion, target resolution
 * through the registry, `with()` override, propagation of
 * `ExchangeRateUnavailableException` and `CurrencyMismatchException`.
 */
final class MoneyConverterTest extends TestCase
{
    public function testConvertHappyPath(): void
    {
        $usdt = Currency::crypto('USDT', 6);
        $btc = Currency::crypto('BTC', 8);
        $registry = self::buildRegistry([$usdt, $btc]);
        $provider = new InMemoryExchangeRateProvider([
            'USDT/BTC' => Decimal::of('0.00002500', 8),
        ]);

        $converter = new MoneyConverter($provider, $registry);
        $result = $converter->convert(Money::of('100.000000', $usdt), $btc);

        self::assertSame('BTC', $result->currency()->code());
        self::assertSame('0.00250000', $result->canonicalString());
    }

    public function testConvertResolvesTargetStringThroughRegistry(): void
    {
        $usdt = Currency::crypto('USDT', 6);
        $btc = Currency::crypto('BTC', 8);
        $registry = self::buildRegistry([$usdt, $btc]);
        $provider = new InMemoryExchangeRateProvider([
            'USDT/BTC' => Decimal::of('0.00002500', 8),
        ]);

        $converter = new MoneyConverter($provider, $registry);
        $result = $converter->convert(Money::of('100.000000', $usdt), 'BTC');

        self::assertSame('BTC', $result->currency()->code());
        self::assertSame('0.00250000', $result->canonicalString());
    }

    public function testConvertUnknownTargetThrowsViaRegistry(): void
    {
        $usd = Currency::iso('USD');
        $registry = self::buildRegistry([$usd]);
        $provider = new InMemoryExchangeRateProvider([]);

        $converter = new MoneyConverter($provider, $registry);

        $this->expectException(UnknownCurrencyException::class);
        $converter->convert(Money::of('100.00', $usd), 'ZZZ');
    }

    public function testConvertPropagatesExchangeRateUnavailable(): void
    {
        $usdt = Currency::crypto('USDT', 6);
        $btc = Currency::crypto('BTC', 8);
        $registry = self::buildRegistry([$usdt, $btc]);
        // Provider with no USDT/BTC pair.
        $provider = new InMemoryExchangeRateProvider([]);

        $converter = new MoneyConverter($provider, $registry);

        try {
            $converter->convert(Money::of('100.000000', $usdt), $btc);
            self::fail('Expected ExchangeRateUnavailableException');
        } catch (ExchangeRateUnavailableException $e) {
            self::assertArrayHasKey('from', $e->context());
            self::assertArrayHasKey('to', $e->context());
        }
    }

    public function testConvertPropagatesCurrencyMismatchOnSameCurrency(): void
    {
        $usdt = Currency::crypto('USDT', 6);
        $registry = self::buildRegistry([$usdt]);
        $provider = new InMemoryExchangeRateProvider([
            'USDT/USDT' => Decimal::of('1.0', 8),
        ]);

        $converter = new MoneyConverter($provider, $registry);

        $this->expectException(CurrencyMismatchException::class);
        $converter->convert(Money::of('100.000000', $usdt), $usdt);
    }

    public function testRateReturnsDecimalWhenProviderHasRate(): void
    {
        $usdt = Currency::crypto('USDT', 6);
        $btc = Currency::crypto('BTC', 8);
        $registry = self::buildRegistry([$usdt, $btc]);
        $provider = new InMemoryExchangeRateProvider([
            'USDT/BTC' => Decimal::of('0.00002500', 8),
        ]);

        $converter = new MoneyConverter($provider, $registry);

        self::assertSame('0.00002500', $converter->rate($usdt, $btc)->canonicalString());
    }

    public function testRateThrowsWhenProviderReturnsNull(): void
    {
        $usdt = Currency::crypto('USDT', 6);
        $btc = Currency::crypto('BTC', 8);
        $registry = self::buildRegistry([$usdt, $btc]);
        $provider = new InMemoryExchangeRateProvider([]);

        $converter = new MoneyConverter($provider, $registry);

        $this->expectException(ExchangeRateUnavailableException::class);
        $converter->rate($usdt, $btc);
    }

    public function testRateResolvesTargetStringThroughRegistry(): void
    {
        $usdt = Currency::crypto('USDT', 6);
        $btc = Currency::crypto('BTC', 8);
        $registry = self::buildRegistry([$usdt, $btc]);
        $provider = new InMemoryExchangeRateProvider([
            'USDT/BTC' => Decimal::of('0.00002500', 8),
        ]);

        $converter = new MoneyConverter($provider, $registry);

        self::assertSame('0.00002500', $converter->rate($usdt, 'BTC')->canonicalString());
    }

    public function testWithReturnsNewInstanceWithOverriddenProvider(): void
    {
        $usdt = Currency::crypto('USDT', 6);
        $btc = Currency::crypto('BTC', 8);
        $registry = self::buildRegistry([$usdt, $btc]);
        $original = new InMemoryExchangeRateProvider([
            'USDT/BTC' => Decimal::of('0.00001500', 8),
        ]);
        $override = new InMemoryExchangeRateProvider([
            'USDT/BTC' => Decimal::of('0.00002500', 8),
        ]);

        $converter = new MoneyConverter($original, $registry);
        $overridden = $converter->with($override);

        self::assertNotSame($converter, $overridden, 'with() must return a new instance.');
        self::assertSame('0.00150000', $converter->convert(Money::of('100.000000', $usdt), $btc)->canonicalString());
        self::assertSame('0.00250000', $overridden->convert(Money::of('100.000000', $usdt), $btc)->canonicalString());
    }

    public function testConvertAllPreservesOrderAndAppliesSameTimestamp(): void
    {
        $usdt = Currency::crypto('USDT', 6);
        $btc = Currency::crypto('BTC', 8);
        $registry = self::buildRegistry([$usdt, $btc]);

        $at = new DateTimeImmutable('2026-07-27T00:00:00+00:00');
        $observedAt = new \stdClass();
        $observedAt->value = [];
        $provider = new MoneyConverterBatchSpyProvider($observedAt);

        $converter = new MoneyConverter($provider, $registry, $at);
        $basket = [
            Money::of('100.000000', $usdt),
            Money::of('50.000000', $usdt),
            Money::of('25.000000', $usdt),
        ];

        $result = $converter->convertAll($basket, $btc);

        self::assertCount(3, $result);
        self::assertSame($btc, $result[0]->currency());
        self::assertSame($btc, $result[1]->currency());
        self::assertSame($btc, $result[2]->currency());

        // Every element received the same $at timestamp.
        $observed = $observedAt->value;
        self::assertCount(3, $observed);
        for ($i = 0; $i < count($observed); ++$i) {
            self::assertSame($at->getTimestamp(), $observed[$i]->getTimestamp());
        }
    }

    public function testConvertAllEmptyIterableReturnsEmptyList(): void
    {
        $usdt = Currency::crypto('USDT', 6);
        $btc = Currency::crypto('BTC', 8);
        $registry = self::buildRegistry([$usdt, $btc]);
        $provider = new InMemoryExchangeRateProvider([]);

        $converter = new MoneyConverter($provider, $registry);

        self::assertSame([], $converter->convertAll([], $btc));
    }

    public function testSumFoldsMixedCurrenciesIntoSingleMoney(): void
    {
        $usdt = Currency::crypto('USDT', 6);
        $btc = Currency::crypto('BTC', 8);
        $eth = Currency::crypto('ETH', 18);
        $registry = self::buildRegistry([$usdt, $btc, $eth]);
        $provider = new InMemoryExchangeRateProvider([
            'USDT/BTC' => Decimal::of('0.00002000', 8),
            'ETH/BTC' => Decimal::of('0.05000000', 8),
        ]);

        $converter = new MoneyConverter($provider, $registry);
        $result = $converter->sum(
            [
                Money::of('100.000000', $usdt),
                Money::of('0.50000000', $eth),
            ],
            $btc,
        );

        // 100 USDT * 0.00002000 = 0.00200000 BTC
        // 0.5  ETH  * 0.05000000 = 0.02500000 BTC
        // sum = 0.02700000 BTC (scale 8)
        self::assertSame('0.02700000', $result->canonicalString());
        self::assertSame($btc, $result->currency());
    }

    public function testSumEmptyIterableThrowsInvalidArgument(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $registry = self::buildRegistry([$btc]);
        $provider = new InMemoryExchangeRateProvider([]);

        $converter = new MoneyConverter($provider, $registry);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot sum zero elements into a target currency.');
        $converter->sum([], $btc);
    }

    public function testWithContinuesToWorkWithConvertAllAndSum(): void
    {
        $usdt = Currency::crypto('USDT', 6);
        $btc = Currency::crypto('BTC', 8);
        $registry = self::buildRegistry([$usdt, $btc]);

        $default = new InMemoryExchangeRateProvider([
            'USDT/BTC' => Decimal::of('0.00001000', 8),
        ]);
        $override = new InMemoryExchangeRateProvider([
            'USDT/BTC' => Decimal::of('0.00003000', 8),
        ]);

        $converter = (new MoneyConverter($default, $registry))->with($override);

        $result = $converter->convertAll([Money::of('100.000000', $usdt)], $btc);

        self::assertSame('0.00300000', $result[0]->canonicalString());
        self::assertSame('0.00300000', $converter->sum([Money::of('100.000000', $usdt)], $btc)->canonicalString());
    }

    public function testInjectedClockOverridesNowForRateAndConvert(): void
    {
        $usdt = Currency::crypto('USDT', 6);
        $btc = Currency::crypto('BTC', 8);
        $registry = self::buildRegistry([$usdt, $btc]);

        $now = new DateTimeImmutable('2026-01-01T00:00:00+00:00');
        $observedAt = new \stdClass();
        $observedAt->value = null;
        $provider = self::buildCapturingProvider($observedAt);

        $converter = new MoneyConverter($provider, $registry, $now);

        $converter->rate($usdt, $btc);

        self::assertNotNull($observedAt->value);
        self::assertInstanceOf(DateTimeImmutable::class, $observedAt->value);
        self::assertSame($now->getTimestamp(), $observedAt->value->getTimestamp());
    }

    public function testWithoutInjectedClockNowIsLazy(): void
    {
        $usdt = Currency::crypto('USDT', 6);
        $btc = Currency::crypto('BTC', 8);
        $registry = self::buildRegistry([$usdt, $btc]);

        $observedAt = new \stdClass();
        $observedAt->value = null;
        $provider = self::buildCapturingProvider($observedAt);

        $converter = new MoneyConverter($provider, $registry);
        $before = new DateTimeImmutable();
        $converter->rate($usdt, $btc);
        $after = new DateTimeImmutable();

        self::assertNotNull($observedAt->value);
        self::assertInstanceOf(DateTimeImmutable::class, $observedAt->value);
        self::assertGreaterThanOrEqual($before->getTimestamp(), $observedAt->value->getTimestamp());
        self::assertLessThanOrEqual($after->getTimestamp(), $observedAt->value->getTimestamp());
    }

    /**
     * Returns a rate provider that captures the timestamp
     * passed to {@see ExchangeRateProviderInterface::getRate()}
     * into the `$observed` object's `value` property. The provider
     * always returns `1.00` so the MoneyConverter's convert/rate
     * paths can complete.
     */
    private static function buildCapturingProvider(\stdClass $observed): ExchangeRateProviderInterface
    {
        return new MoneyConverterTestCapturingProvider($observed);
    }

    /**
     * @param list<Currency> $currencies
     */
    private static function buildRegistry(array $currencies): CurrencyRegistryInterface
    {
        return CurrencyRegistry::mutable($currencies, 1);
    }
}
