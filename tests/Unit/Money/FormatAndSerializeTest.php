<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Money;

use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Money;
use PHPUnit\Framework\TestCase;

final class FormatAndSerializeTest extends TestCase
{
    public function testFormatReturnsCanonicalValueAndCode(): void
    {
        $money = Money::of('0.12345678', Currency::crypto('BTC', 8));

        self::assertSame('0.12345678 BTC', $money->format());
    }

    public function testFormatIgnoresLocaleForNow(): void
    {
        $money = Money::of('0.12345678', Currency::crypto('BTC', 8));

        self::assertSame('0.12345678 BTC', $money->format('en-US'));
        self::assertSame('0.12345678 BTC', $money->format('fr-FR'));
    }

    public function testFormatHandlesZeroScale(): void
    {
        $money = Money::of('1234', Currency::iso('XOF'));

        self::assertSame('1234 XOF', $money->format());
    }

    public function testFormatHandlesNegativeAmount(): void
    {
        $money = Money::of('-0.12345678', Currency::crypto('BTC', 8));

        self::assertSame('-0.12345678 BTC', $money->format());
    }

    public function testJsonSerializeReturnsAmountAndCurrency(): void
    {
        $money = Money::of('0.12345678', Currency::crypto('BTC', 8));

        self::assertSame(['amount' => '0.12345678', 'currency' => 'BTC'], $money->jsonSerialize());
    }

    public function testJsonSerializeRoundTripsThroughJsonEncodeAndDecode(): void
    {
        $money = Money::of('0.12345678', Currency::crypto('BTC', 8));

        $encoded = json_encode($money, JSON_THROW_ON_ERROR);
        $decoded = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(['amount' => '0.12345678', 'currency' => 'BTC'], $decoded);
    }

    public function testJsonSerializeRoundTripsThroughFromCanonicalString(): void
    {
        $original = Money::of('0.12345678', Currency::crypto('BTC', 8));

        $encoded = json_encode($original, JSON_THROW_ON_ERROR);
        /** @var array{amount: string, currency: string} $decoded */
        $decoded = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);

        $reconstructed = Money::fromCanonicalString($decoded['amount'], Currency::crypto($decoded['currency'], 8));

        self::assertTrue($original->equals($reconstructed));
    }

    public function testJsonSerializeHandlesZeroScale(): void
    {
        $money = Money::of('100', Currency::iso('XOF'));

        self::assertSame(
            ['amount' => '100', 'currency' => 'XOF'],
            $money->jsonSerialize(),
        );
    }
}
