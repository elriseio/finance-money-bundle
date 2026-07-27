<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Money;

use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ComparisonTest extends TestCase
{
    /**
     * @return iterable<string, array{Money, Money, int}>
     */
    public static function compareCasesProvider(): iterable
    {
        $usd = Currency::iso('USD');

        yield 'less-than' => [Money::of('1.00', $usd), Money::of('1.50', $usd), -1];
        yield 'equal' => [Money::of('1.00', $usd), Money::of('1.00', $usd), 0];
        yield 'greater-than' => [Money::of('2.00', $usd), Money::of('1.00', $usd), 1];
        yield 'negative-less-than' => [Money::of('-2.00', $usd), Money::of('-1.00', $usd), -1];
        yield 'negative-equal' => [Money::of('-1.00', $usd), Money::of('-1.00', $usd), 0];
    }

    #[DataProvider('compareCasesProvider')]
    public function testCompareReturnsSignedInteger(Money $a, Money $b, int $expected): void
    {
        self::assertSame($expected, $a->compare($b));
    }

    public function testIsZeroOnZero(): void
    {
        $usd = Currency::iso('USD');

        self::assertTrue(Money::zero($usd)->isZero());
        self::assertFalse(Money::of('0.01', $usd)->isZero());
    }

    public function testIsPositiveAndIsNegative(): void
    {
        $usd = Currency::iso('USD');
        $pos = Money::of('100.50', $usd);
        $neg = Money::of('-100.50', $usd);
        $zero = Money::zero($usd);

        self::assertTrue($pos->isPositive());
        self::assertFalse($pos->isNegative());

        self::assertTrue($neg->isNegative());
        self::assertFalse($neg->isPositive());

        self::assertFalse($zero->isPositive());
        self::assertFalse($zero->isNegative());
    }

    public function testEqualsReturnsTrueForSameAmountAndCurrency(): void
    {
        $usd = Currency::iso('USD');
        $a = Money::of('100.50', $usd);
        $b = Money::of('100.50', $usd);

        self::assertTrue($a->equals($b));
    }

    public function testEqualsReturnsFalseForDifferentAmount(): void
    {
        $usd = Currency::iso('USD');
        $a = Money::of('100.50', $usd);
        $b = Money::of('100.51', $usd);

        self::assertFalse($a->equals($b));
    }

    public function testEqualsReturnsFalseForDifferentCurrencyWithoutThrowing(): void
    {
        $a = Money::of('100.50', Currency::iso('USD'));
        $b = Money::of('100.50', Currency::iso('EUR'));

        self::assertFalse($a->equals($b), 'equals must be lenient on currency mismatch and return false.');
    }

    public function testEqualsReturnsTrueForZeroAcrossDifferentInstances(): void
    {
        $usd = Currency::iso('USD');
        $a = Money::zero($usd);
        $b = Money::fromMinor(0, $usd);

        self::assertTrue($a->equals($b));
    }
}
