<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Currency;

use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Currency\CurrencyType;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CurrencyTest extends TestCase
{
    public function testIsoNormalisesAndValidatesAlpha3(): void
    {
        $c = Currency::iso('usd', '840', '$', 'United States dollar');

        self::assertSame('USD', $c->code());
        self::assertSame('840', $c->numericCode());
        self::assertSame(0, $c->scale());
        self::assertSame(CurrencyType::Fiat, $c->type());
        self::assertSame('$', $c->symbol());
        self::assertSame('United States dollar', $c->name());
    }

    public function testIsoDefaultsSymbolAndNameToCode(): void
    {
        $c = Currency::iso('eur');

        self::assertSame('EUR', $c->symbol());
        self::assertSame('EUR', $c->name());
    }

    public function testIsoRejectsNonAlpha3(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('ISO-4217 alpha-3 code must be exactly three ASCII letters');

        Currency::iso('US');
    }

    public function testIsoRejectsNonAlphaNumeric(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Currency code "U$D" must contain only ASCII letters and digits.');

        Currency::iso('U$D');
    }

    public function testIsoRejectsBadNumericCode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('ISO-4217 numeric code must be exactly three ASCII digits');

        Currency::iso('USD', '84');
    }

    public function testIsoRejectsEmptyCode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Currency code must not be empty.');

        Currency::iso('   ');
    }

    public function testCryptoAcceptsEthWeiScale(): void
    {
        $c = Currency::crypto('eth', 18, 'Ξ', 'Ether');

        self::assertSame('ETH', $c->code());
        self::assertSame(18, $c->scale());
        self::assertSame(CurrencyType::Crypto, $c->type());
        self::assertSame('Ξ', $c->symbol());
        self::assertSame('Ether', $c->name());
        self::assertNull($c->numericCode());
    }

    public function testCryptoDefaultsScaleToZero(): void
    {
        $c = Currency::crypto('btc');

        self::assertSame(0, $c->scale());
        self::assertSame(CurrencyType::Crypto, $c->type());
    }

    public function testCryptoRejectsScaleAbove18(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Crypto currency scale must be between 0 and 18 inclusive');

        Currency::crypto('usdc', 19);
    }

    public function testCryptoRejectsNegativeScale(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Crypto currency scale must be between 0 and 18 inclusive');

        Currency::crypto('btc', -1);
    }

    public function testCryptoRejectsTooShortCode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Crypto code length must be between 3 and 12 ASCII characters');

        Currency::crypto('BT');
    }

    public function testCryptoRejectsTooLongCode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Crypto code length must be between 3 and 12 ASCII characters');

        Currency::crypto('THISISTOOLONGCODE');
    }

    public function testCustomAcceptsArbitraryScaleAndDefaults(): void
    {
        $c = Currency::custom('POINTS', 0, 'P', 'Loyalty Points');

        self::assertSame('POINTS', $c->code());
        self::assertSame(0, $c->scale());
        self::assertSame(CurrencyType::Custom, $c->type());
        self::assertSame('P', $c->symbol());
        self::assertSame('Loyalty Points', $c->name());
    }

    public function testCustomDefaultsSymbolAndNameToCode(): void
    {
        $c = Currency::custom('GOLD');

        self::assertSame('GOLD', $c->symbol());
        self::assertSame('GOLD', $c->name());
    }

    public function testCustomRejectsScaleOutOfRange(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Custom currency scale must be between 0 and 18 inclusive');

        Currency::custom('BONUS', 25);
    }

    public function testIsSameCurrencyComparesCodeOnly(): void
    {
        $left = Currency::iso('USD', '840', '$', 'United States dollar');
        $right = Currency::iso('USD', '999', 'US$', 'United States dollar (alt)');
        $other = Currency::iso('EUR');

        self::assertTrue($left->isSameCurrency($right));
        self::assertFalse($left->isSameCurrency($other));
    }

    public function testIsSameCurrencyIsCaseSensitiveOnCanonicalCode(): void
    {
        $usd = Currency::iso('USD');
        $eur = Currency::iso('EUR');

        self::assertTrue($usd->isSameCurrency($usd));
        self::assertFalse($usd->isSameCurrency($eur));
    }
}
