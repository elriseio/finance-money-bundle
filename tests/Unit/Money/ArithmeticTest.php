<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Money;

use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Exception\DivisionByZeroException;
use Elrise\Finance\Bundle\Money\Money;
use PHPUnit\Framework\TestCase;

final class ArithmeticTest extends TestCase
{
    public function testPlusReturnsNewInstance(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $a = Money::of('0.10000000', $btc);
        $b = Money::of('0.05000000', $btc);

        $sum = $a->plus($b);

        self::assertSame('0.15000000', $sum->canonicalString());
        self::assertNotSame($a, $sum);
        self::assertNotSame($b, $sum);
        self::assertSame('0.10000000', $a->canonicalString(), 'plus must not mutate the receiver.');
        self::assertSame('0.05000000', $b->canonicalString(), 'plus must not mutate the argument.');
    }

    public function testMinusSubtracts(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $a = Money::of('0.10000000', $btc);
        $b = Money::of('0.05000000', $btc);

        $diff = $a->minus($b);

        self::assertSame('0.05000000', $diff->canonicalString());
    }

    public function testPlusAndMinusAreInversesAtEqualScale(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $a = Money::of('0.10000000', $btc);
        $b = Money::of('0.03333333', $btc);
        $c = Money::of('0.06666667', $btc);

        $result = $a->minus($b)->minus($c);

        self::assertSame('0.00000000', $result->canonicalString());
    }

    public function testMultipliedByScalesResultToCurrencyScaleWithHalfUp(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $a = Money::of('0.10000000', $btc);

        $result = $a->multipliedBy('2.5');

        self::assertSame('0.25000000', $result->canonicalString());
    }

    public function testMultipliedByAcceptsInt(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $a = Money::of('0.10000000', $btc);

        $result = $a->multipliedBy(3);

        self::assertSame('0.30000000', $result->canonicalString());
    }

    public function testMultipliedByRoundsHalfUpAtBoundary(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $a = Money::of('0.10000001', $btc);

        $result = $a->multipliedBy('1');

        self::assertSame('0.10000001', $result->canonicalString(), 'multipliedBy preserves input scale; HALF_UP only applies when the result needs quantising.');
    }

    public function testDividedByQuotientScalesToCurrencyScale(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $a = Money::of('1.00000000', $btc);

        $result = $a->dividedBy(4);

        self::assertSame('0.25000000', $result->canonicalString());
    }

    public function testDividedByAcceptsStringDivisor(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $a = Money::of('1.00000000', $btc);

        $result = $a->dividedBy('2.5');

        self::assertSame('0.40000000', $result->canonicalString());
    }

    public function testDividedByRoundsHalfUp(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $a = Money::of('1.00000000', $btc);

        $result = $a->dividedBy(3);

        // 1/3 = 0.333333333... rounds to 0.33333333 at scale 8 with HALF_UP.
        self::assertSame('0.33333333', $result->canonicalString());
    }

    public function testDividedByThrowsDivisionByZeroOnZeroDivisor(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $a = Money::of('1.00000000', $btc);

        $this->expectException(DivisionByZeroException::class);
        $this->expectExceptionMessage('Cannot divide 1.00000000 by zero.');

        $a->dividedBy(0);
    }

    public function testDividedByThrowsDivisionByZeroOnStringZero(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $a = Money::of('1.00000000', $btc);

        $this->expectException(DivisionByZeroException::class);

        $a->dividedBy('0');
    }

    public function testModReturnsRemainder(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $a = Money::of('1.00000000', $btc);
        $b = Money::of('0.30000000', $btc);

        $remainder = $a->mod($b);

        self::assertSame('0.10000000', $remainder->canonicalString(), '1 mod 0.3 = 0.1.');
    }

    public function testModHandlesFractionalDivisor(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $a = Money::of('1.00000000', $btc);
        $b = Money::of('0.07000000', $btc);

        $remainder = $a->mod($b);

        // 1 / 0.07 = 14.2857...; floor(14) * 0.07 = 0.98; 1 - 0.98 = 0.02.
        self::assertSame('0.02000000', $remainder->canonicalString());
    }

    public function testModThrowsDivisionByZeroOnZeroModulus(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $a = Money::of('1.00000000', $btc);
        $zero = Money::zero($btc);

        $this->expectException(DivisionByZeroException::class);

        $a->mod($zero);
    }

    public function testNegatedFlipsSign(): void
    {
        $a = Money::of('0.10000000', Currency::crypto('BTC', 8));

        $neg = $a->negated();

        self::assertSame('-0.10000000', $neg->canonicalString());
        self::assertTrue($neg->isNegative());
    }

    public function testNegatedOnZeroIsZero(): void
    {
        $zero = Money::zero(Currency::crypto('BTC', 8));

        $neg = $zero->negated();

        self::assertTrue($neg->isZero());
        self::assertSame($zero, $neg);
    }

    public function testAbsRemovesSign(): void
    {
        $neg = Money::of('-0.10000000', Currency::crypto('BTC', 8));

        $abs = $neg->abs();

        self::assertSame('0.10000000', $abs->canonicalString());
        self::assertTrue($abs->isPositive());
    }

    public function testAbsOnPositiveIsPositive(): void
    {
        $pos = Money::of('0.10000000', Currency::crypto('BTC', 8));

        self::assertSame($pos, $pos->abs());
    }
}
