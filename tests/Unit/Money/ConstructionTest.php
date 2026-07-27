<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Money;

use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Currency\CurrencyRegistry;
use Elrise\Finance\Bundle\Money\Exception\UnknownCurrencyException;
use Elrise\Finance\Bundle\Money\Money;
use Elrise\Finance\Bundle\Money\MoneyRegistry;
use PHPUnit\Framework\TestCase;

final class ConstructionTest extends TestCase
{
    protected function setUp(): void
    {
        MoneyRegistry::reset();
    }

    protected function tearDown(): void
    {
        MoneyRegistry::reset();
    }

    public function testOfAcceptsStringWithCurrencyInstance(): void
    {
        $btc = Currency::crypto('BTC', 8);

        $money = Money::of('100.50', $btc);

        self::assertSame('100.50000000', $money->canonicalString());
        self::assertSame(10050000000, $money->minorUnits());
        self::assertSame('BTC', $money->currency()->code());
    }

    public function testOfAcceptsIntWithCurrencyInstance(): void
    {
        $xof = Currency::iso('XOF'); // scale 0

        $money = Money::of(100, $xof);

        self::assertSame('100', $money->canonicalString());
        self::assertSame(100, $money->minorUnits());
    }

    public function testOfAcceptsNegativeString(): void
    {
        $btc = Currency::crypto('BTC', 8);

        $money = Money::of('-100.50', $btc);

        self::assertSame('-100.50000000', $money->canonicalString());
        self::assertSame(-10050000000, $money->minorUnits());
    }

    public function testOfAcceptsZero(): void
    {
        $btc = Currency::crypto('BTC', 8);

        $money = Money::of('0.00', $btc);

        self::assertSame('0.00000000', $money->canonicalString());
        self::assertSame(0, $money->minorUnits());
        self::assertTrue($money->isZero());
    }

    public function testOfRespectsZeroDecimalScale(): void
    {
        $xof = Currency::iso('XOF');

        $money = Money::of('1234', $xof);

        self::assertSame('1234', $money->canonicalString());
        self::assertSame(1234, $money->minorUnits());
    }

    public function testOfRespectsScaleEightForCrypto(): void
    {
        $btc = Currency::crypto('BTC', 8);

        $money = Money::of('0.12345678', $btc);

        self::assertSame(8, $money->currency()->scale());
        self::assertSame('0.12345678', $money->canonicalString());
        self::assertSame(12345678, $money->minorUnits());
    }

    public function testZeroFactoryReturnsZeroAtCurrencyScale(): void
    {
        $btc = Currency::crypto('BTC', 8);

        $money = Money::zero($btc);

        self::assertTrue($money->isZero());
        self::assertSame('0.00000000', $money->canonicalString());
        self::assertSame(0, $money->minorUnits());
        self::assertSame('BTC', $money->currency()->code());
    }

    public function testZeroFactoryOnZeroScaleCurrency(): void
    {
        $xof = Currency::iso('XOF');

        $money = Money::zero($xof);

        self::assertTrue($money->isZero());
        self::assertSame('0', $money->canonicalString());
        self::assertSame(0, $money->minorUnits());
    }

    public function testFromMinorConvertsToCanonicalAtCurrencyScale(): void
    {
        $btc = Currency::crypto('BTC', 8);

        $money = Money::fromMinor(12345678, $btc);

        self::assertSame('0.12345678', $money->canonicalString());
        self::assertSame(12345678, $money->minorUnits());
    }

    public function testFromMinorPreservesNegativeSign(): void
    {
        $btc = Currency::crypto('BTC', 8);

        $money = Money::fromMinor(-12345678, $btc);

        self::assertSame('-0.12345678', $money->canonicalString());
        self::assertSame(-12345678, $money->minorUnits());
    }

    public function testFromCanonicalStringParsesAndQuantizesToCurrencyScale(): void
    {
        $btc = Currency::crypto('BTC', 8);

        $money = Money::fromCanonicalString('0.123456780', $btc);

        self::assertSame('0.12345678', $money->canonicalString());
    }

    public function testFromCanonicalStringRoundsHalfUpAtTargetScale(): void
    {
        $btc = Currency::crypto('BTC', 8);

        // 0.123456785 at scale 8 rounds to 0.12345679 with HALF_UP.
        $money = Money::fromCanonicalString('0.123456785', $btc);

        self::assertSame('0.12345679', $money->canonicalString());
    }

    public function testOfRejectsInvalidString(): void
    {
        $btc = Currency::crypto('BTC', 8);

        $this->expectException(\Elrise\Finance\Bundle\Money\Exception\DomainException::class);

        Money::of('not-a-number', $btc);
    }

    public function testOfResolvesCodeThroughDefaultRegistry(): void
    {
        MoneyRegistry::setDefault(CurrencyRegistry::fromCatalogue([
            Currency::iso('USD'),
            Currency::iso('EUR'),
        ], 1));

        $money = Money::of('100', 'USD');

        self::assertSame('USD', $money->currency()->code());
        self::assertSame('100', $money->canonicalString(), 'USD ships with scale 0 in this bundle, so 100 USD canonicalises to "100" with no fractional digits.');
    }

    public function testOfAcceptsLowerCaseCodeViaRegistry(): void
    {
        MoneyRegistry::setDefault(CurrencyRegistry::fromCatalogue([
            Currency::crypto('BTC', 8),
        ], 1));

        $money = Money::of('0.5', 'btc');

        self::assertSame('BTC', $money->currency()->code());
        self::assertSame('0.50000000', $money->canonicalString());
    }

    public function testOfThrowsUnknownCurrencyWhenNoRegistryConfigured(): void
    {
        try {
            Money::of('100', 'USD');
            self::fail('Expected UnknownCurrencyException when no default registry is configured.');
        } catch (UnknownCurrencyException $e) {
            self::assertSame('USD', $e->context()['code']);
            self::assertSame('NOT_FOUND', $e->errorCode());
        }
    }

    public function testOfThrowsUnknownCurrencyWhenCodeAbsentFromRegistry(): void
    {
        MoneyRegistry::setDefault(CurrencyRegistry::fromCatalogue([
            Currency::crypto('BTC', 8),
        ], 1));

        $this->expectException(UnknownCurrencyException::class);

        Money::of('100', 'ZZZ');
    }

    public function testTryFromAnyReturnsMoneyWhenInputIsSameCurrency(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $a = Money::of('0.5', $btc);

        self::assertSame($a, Money::tryFromAny($a, $btc));
    }

    public function testTryFromAnyReturnsNullWhenInputIsDifferentCurrency(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $eth = Currency::crypto('ETH', 18);
        $a = Money::of('0.5', $btc);

        self::assertNull(Money::tryFromAny($a, $eth));
    }

    public function testTryFromAnyAcceptsString(): void
    {
        $btc = Currency::crypto('BTC', 8);

        $money = Money::tryFromAny('0.12345678', $btc);

        self::assertNotNull($money);
        self::assertSame('0.12345678', $money->canonicalString());
    }

    public function testTryFromAnyAcceptsInt(): void
    {
        $xof = Currency::iso('XOF'); // scale 0

        $money = Money::tryFromAny(100, $xof);

        self::assertNotNull($money);
        self::assertSame('100', $money->canonicalString());
    }

    public function testTryFromAnyReturnsNullOnInvalidString(): void
    {
        $btc = Currency::crypto('BTC', 8);

        self::assertNull(Money::tryFromAny('not-a-number', $btc));
        self::assertNull(Money::tryFromAny('', $btc));
    }

    public function testTryFromAnyReturnsNullOnFloat(): void
    {
        $btc = Currency::crypto('BTC', 8);

        self::assertNull(Money::tryFromAny(1.5, $btc));
    }

    public function testTryFromAnyReturnsNullOnNull(): void
    {
        $btc = Currency::crypto('BTC', 8);

        self::assertNull(Money::tryFromAny(null, $btc));
    }
}
