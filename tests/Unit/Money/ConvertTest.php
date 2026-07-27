<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Money;

use DateTimeImmutable;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use Elrise\Finance\Bundle\Money\Exception\CurrencyMismatchException;
use Elrise\Finance\Bundle\Money\Exception\ExchangeRateUnavailableException;
use Elrise\Finance\Bundle\Money\ExchangeRate\InMemoryExchangeRateProvider;
use Elrise\Finance\Bundle\Money\Money;
use Elrise\Finance\Bundle\Money\Tests\Unit\Money\Support\CapturingExchangeRateProvider;
use PHPUnit\Framework\TestCase;

final class ConvertTest extends TestCase
{
    public function testConvertAppliesRateAndQuantisesToTargetScale(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $usd = Currency::iso('USD'); // scale 0 in this bundle.
        $provider = new InMemoryExchangeRateProvider([
            'BTC/USD' => Decimal::of('50000', 8),
        ]);
        $amount = Money::of('0.10000000', $btc);

        $converted = $amount->convert($usd, $provider);

        self::assertSame('USD', $converted->currency()->code());
        self::assertSame('5000', $converted->canonicalString(), 'USD ships at scale 0, so 5000.00 USD canonicalises to "5000".');
    }

    public function testConvertRaisesCurrencyMismatchExceptionWhenTargetIsSameAsSource(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $provider = new InMemoryExchangeRateProvider([
            'BTC/BTC' => Decimal::of('1.00', 8),
        ]);
        $amount = Money::of('0.10000000', $btc);

        try {
            $amount->convert($btc, $provider);
            self::fail('Expected CurrencyMismatchException when converting to the same currency.');
        } catch (CurrencyMismatchException $e) {
            self::assertSame('MISMATCH', $e->errorCode());
            self::assertSame('BTC', $e->context()['code_from']);
            self::assertSame('BTC', $e->context()['code_to']);
        }
    }

    public function testConvertRaisesExchangeRateUnavailableWhenProviderReturnsNull(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $usd = Currency::iso('USD');
        $provider = new CapturingExchangeRateProvider(null);
        $amount = Money::of('0.10000000', $btc);
        $at = new DateTimeImmutable('2026-07-27T00:00:00+00:00');

        try {
            $amount->convert($usd, $provider, $at);
            self::fail('Expected ExchangeRateUnavailableException.');
        } catch (ExchangeRateUnavailableException $e) {
            self::assertSame('MISSING', $e->errorCode());
            self::assertSame('BTC', $e->context()['from']);
            self::assertSame('USD', $e->context()['to']);
            self::assertSame('2026-07-27T00:00:00+00:00', $e->context()['as_of']);
            self::assertSame(CapturingExchangeRateProvider::class, $e->context()['source']);
        }
    }

    public function testConvertUsesProvidedTimestamp(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $usd = Currency::iso('USD');
        $provider = new CapturingExchangeRateProvider(Decimal::of('50000', 8));
        $amount = Money::of('0.10000000', $btc);
        $at = new DateTimeImmutable('2024-01-01T00:00:00+00:00');

        $amount->convert($usd, $provider, $at);

        self::assertSame($at, $provider->lastAt);
    }

    public function testConvertDefaultsTimestampToNowWhenOmitted(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $usd = Currency::iso('USD');
        $provider = new CapturingExchangeRateProvider(Decimal::of('50000', 8));
        $amount = Money::of('0.10000000', $btc);

        $before = new DateTimeImmutable();
        $amount->convert($usd, $provider);
        $after = new DateTimeImmutable();

        self::assertNotNull($provider->lastAt);
        self::assertGreaterThanOrEqual($before->getTimestamp(), $provider->lastAt->getTimestamp());
        self::assertLessThanOrEqual($after->getTimestamp(), $provider->lastAt->getTimestamp());
    }

    public function testConvertRoundsHalfUpAtTargetScale(): void
    {
        $usd = Currency::iso('USD'); // scale 0
        $xof = Currency::iso('XOF'); // scale 0
        $provider = new InMemoryExchangeRateProvider([
            'USD/XOF' => Decimal::of('604.5', 8),
        ]);
        $amount = Money::of('1', $usd);

        $converted = $amount->convert($xof, $provider);

        // 604.5 rounds to 605 at scale 0 (HALF_UP).
        self::assertSame('XOF', $converted->currency()->code());
        self::assertSame('605', $converted->canonicalString());
    }

    public function testConvertDifferentScales(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $usdt = Currency::crypto('USDT', 6);
        $provider = new InMemoryExchangeRateProvider([
            'BTC/USDT' => Decimal::of('50000', 8),
        ]);
        $amount = Money::of('0.10000000', $btc);

        $converted = $amount->convert($usdt, $provider);

        self::assertSame('USDT', $converted->currency()->code());
        self::assertSame('5000.000000', $converted->canonicalString(), 'USDT carries 6 decimals, so 5000 USDT renders with 6 fractional digits.');
    }
}
