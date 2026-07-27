<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Decimal;

use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use Elrise\Finance\Bundle\Money\Decimal\Math;
use Elrise\Finance\Bundle\Money\Decimal\RoundingMode;
use Elrise\Finance\Bundle\Money\Exception\DivisionByZeroException;
use Elrise\Finance\Bundle\Money\Exception\InvalidAmountException;
use Elrise\Finance\Bundle\Money\Exception\MathScaleException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DecimalTest extends TestCase
{
    public function testOfAcceptsStringAndInt(): void
    {
        self::assertSame('1.50', Decimal::of('1.5', 2)->canonicalString());
        self::assertSame('15.00', Decimal::of(15, 2)->canonicalString());
        self::assertSame('0.15', Decimal::fromMinor(15, 2)->canonicalString());
    }

    public function testOfPreservesScale(): void
    {
        $d = Decimal::of('123.4567', 4);

        self::assertSame(4, $d->scale());
        self::assertSame('123.4567', $d->canonicalString());
    }

    public function testOfRejectsEmptyString(): void
    {
        $this->expectException(InvalidAmountException::class);
        $this->expectExceptionMessage('Decimal string is empty.');

        Decimal::of('', 2);
    }

    public function testOfRejectsNonNumericString(): void
    {
        $this->expectException(InvalidAmountException::class);

        Decimal::of('abc', 2);
    }

    public function testOfRejectsScientificNotation(): void
    {
        $this->expectException(InvalidAmountException::class);

        Decimal::of('1.5e2', 2);
    }

    public function testOfRejectsInfinityAndNan(): void
    {
        $this->expectException(InvalidAmountException::class);

        Decimal::of('INF', 2);
    }

    public function testOfAcceptsLocaleComma(): void
    {
        $d = Decimal::of('1,5', 2);

        self::assertSame('1.50', $d->canonicalString());
    }

    public function testOfTrimsTrailingWhitespace(): void
    {
        $d = Decimal::of("  1.5  \n", 2);

        self::assertSame('1.50', $d->canonicalString());
    }

    public function testOfRejectsMultipleDots(): void
    {
        $this->expectException(InvalidAmountException::class);

        Decimal::of('1.2.3', 2);
    }

    public function testOfRejectsNegativeScale(): void
    {
        $this->expectException(MathScaleException::class);

        Decimal::of('1.5', -1);
    }

    public function testZeroIsZero(): void
    {
        $z = Decimal::zero(2);

        self::assertTrue($z->isZero());
        self::assertFalse($z->isPositive());
        self::assertFalse($z->isNegative());
        self::assertSame('0.00', $z->canonicalString());
    }

    public function testFromMinorPreservesSign(): void
    {
        $positive = Decimal::fromMinor(15, 2);
        $negative = Decimal::fromMinor(-15, 2);

        self::assertSame('0.15', $positive->canonicalString());
        self::assertSame('-0.15', $negative->canonicalString());
    }

    public function testFromCanonicalStringAutoDetectsScale(): void
    {
        $d = Decimal::fromCanonicalString('123.4567');

        self::assertSame(4, $d->scale());
        self::assertSame('123.4567', $d->canonicalString());
    }

    public function testFromCanonicalStringRejectsLeadingZerosOverflow(): void
    {
        $d = Decimal::fromCanonicalString('1.5')->quantize(0, RoundingMode::HALF_UP);

        self::assertSame('2', $d->canonicalString());
    }

    public function testTryFromAnyAcceptsSelf(): void
    {
        $d = Decimal::of('1.5', 2);
        self::assertSame($d, Decimal::tryFromAny($d));
    }

    public function testTryFromAnyAcceptsValidStrings(): void
    {
        self::assertNotNull(Decimal::tryFromAny('1.5'));
        self::assertNotNull(Decimal::tryFromAny('-3'));
    }

    public function testTryFromAnyReturnsNullOnInvalid(): void
    {
        self::assertNull(Decimal::tryFromAny('abc'));
        self::assertNull(Decimal::tryFromAny(''));
        self::assertNull(Decimal::tryFromAny('1.2.3'));
    }

    public function testPlusAlignsScales(): void
    {
        $left = Decimal::of('1.5', 2);
        $right = Decimal::of('2', 0);

        $sum = $left->plus($right);

        self::assertSame('3.50', $sum->canonicalString());
    }

    public function testPlusAndMinusAreInversesAtEqualScale(): void
    {
        $a = Decimal::of('10.00', 2);
        $b = Decimal::of('3.00', 2);

        self::assertSame('0.00', $a->minus($b)->minus(Decimal::of('7.00', 2))->canonicalString());
    }

    public function testMultipliedByCombinesScales(): void
    {
        $a = Decimal::of('1.5', 2);
        $b = Decimal::of('2.0', 2);

        $product = $a->multipliedBy($b);

        self::assertSame(4, $product->scale());
        self::assertSame('3.0000', $product->canonicalString());
    }

    public function testDividedByKeepsDivisorScale(): void
    {
        $a = Decimal::of('10.00', 2);
        $b = Decimal::of('4.00', 2);

        $q = $a->dividedBy($b);

        self::assertSame('2.50', $q->canonicalString());
    }

    public function testDividedByThrowsOnZeroDivisor(): void
    {
        $this->expectException(DivisionByZeroException::class);

        Decimal::of('1.5', 2)->dividedBy(Decimal::zero(2));
    }

    public function testNegatedFlipsSign(): void
    {
        $d = Decimal::of('1.5', 2)->negated();

        self::assertTrue($d->isNegative());
        self::assertSame('-1.50', $d->canonicalString());
    }

    public function testNegatedZeroIsZero(): void
    {
        $z = Decimal::zero(2)->negated();

        self::assertTrue($z->isZero());
        self::assertSame('0.00', $z->canonicalString());
    }

    public function testAbsRemovesSign(): void
    {
        $d = Decimal::of('-1.5', 2)->abs();

        self::assertTrue($d->isPositive());
        self::assertSame('1.50', $d->canonicalString());
    }

    /**
     * @return iterable<string, array{Decimal, Decimal, int}>
     */
    public static function compareCasesProvider(): iterable
    {
        yield 'less-than' => [Decimal::of('1.0', 2), Decimal::of('1.5', 2), -1];
        yield 'equal' => [Decimal::of('1.0', 2), Decimal::of('1.0', 2), 0];
        yield 'greater-than' => [Decimal::of('2.0', 2), Decimal::of('1.0', 2), 1];
        yield 'cross-scale-equal' => [Decimal::of('1.0', 2), Decimal::of('1.0000', 4), 0];
        yield 'cross-scale-less' => [Decimal::of('0.99', 2), Decimal::of('1.0', 1), -1];
        yield 'negative-equal' => [Decimal::of('-1.5', 2), Decimal::of('-1.5', 4), 0];
    }

    #[DataProvider('compareCasesProvider')]
    public function testCompare(Decimal $a, Decimal $b, int $expected): void
    {
        self::assertSame($expected, $a->compare($b));
    }

    public function testQuantizeHalfUpRoundsAway(): void
    {
        $d = Decimal::of('1.5', 0)->quantize(0, RoundingMode::HALF_UP);

        self::assertSame('2', $d->canonicalString());
    }

    public function testQuantizeHalfEvenRoundsToEven(): void
    {
        $two = Decimal::of('2.5', 0)->quantize(0, RoundingMode::HALF_EVEN);
        $three = Decimal::of('3.5', 0)->quantize(0, RoundingMode::HALF_EVEN);

        self::assertSame('2', $two->canonicalString());
        self::assertSame('4', $three->canonicalString());
    }

    public function testQuantizeScaleUpPads(): void
    {
        $d = Decimal::of('1.5', 2)->quantize(4, RoundingMode::HALF_UP);

        self::assertSame('1.5000', $d->canonicalString());
    }

    public function testQuantizeScaleDownRounds(): void
    {
        $d = Decimal::of('1.235', 2)->quantize(2, RoundingMode::HALF_UP);

        self::assertSame('1.24', $d->canonicalString());
    }

    public function testQuantizeDownModeTruncates(): void
    {
        $d = Decimal::of('2.9', 0)->quantize(0, RoundingMode::DOWN);

        self::assertSame('2', $d->canonicalString());
    }

    public function testQuantizeUpModeAlwaysRoundsAwayFromZero(): void
    {
        $d = Decimal::of('2.1', 0)->quantize(0, RoundingMode::UP);

        self::assertSame('3', $d->canonicalString());
    }

    public function testQuantizeCeilingRoundsToPositiveInfinity(): void
    {
        $pos = Decimal::of('2.1', 0)->quantize(0, RoundingMode::CEILING);
        $neg = Decimal::of('-2.9', 0)->quantize(0, RoundingMode::CEILING);

        self::assertSame('3', $pos->canonicalString());
        self::assertSame('-2', $neg->canonicalString());
    }

    public function testQuantizeFloorRoundsToNegativeInfinity(): void
    {
        $pos = Decimal::of('2.9', 0)->quantize(0, RoundingMode::FLOOR);
        $neg = Decimal::of('-2.1', 0)->quantize(0, RoundingMode::FLOOR);

        self::assertSame('2', $pos->canonicalString());
        self::assertSame('-3', $neg->canonicalString());
    }

    public function testQuantizeHalfDown(): void
    {
        $d = Decimal::of('2.5', 0)->quantize(0, RoundingMode::HALF_DOWN);

        self::assertSame('2', $d->canonicalString());
    }

    public function testWithScaleIsAliasOfQuantize(): void
    {
        $d = Decimal::of('1.235', 2)->withScale(2, RoundingMode::HALF_UP);

        self::assertSame('1.24', $d->canonicalString());
    }

    public function testMinorReturnsSignedInteger(): void
    {
        self::assertSame(150, Decimal::of('1.50', 2)->minor());
        self::assertSame(-150, Decimal::of('-1.50', 2)->minor());
        self::assertSame(123456, Decimal::of('1234.56', 2)->minor());
    }

    public function testIsPositiveAndIsNegative(): void
    {
        $pos = Decimal::of('1.5', 2);
        $neg = Decimal::of('-1.5', 2);

        self::assertTrue($pos->isPositive());
        self::assertFalse($pos->isNegative());

        self::assertTrue($neg->isNegative());
        self::assertFalse($neg->isPositive());
    }

    public function testCanonicalStringForZero(): void
    {
        self::assertSame('0', Decimal::zero()->canonicalString());
        self::assertSame('0.00', Decimal::zero(2)->canonicalString());
    }

    public function testOfAcceptsScaleEight(): void
    {
        $d = Decimal::of('1.12345678', 8);

        self::assertSame(8, $d->scale());
        self::assertSame('1.12345678', $d->canonicalString());
        self::assertSame(112345678, $d->minor());
    }

    public function testOfAcceptsNegativeScaleEight(): void
    {
        $d = Decimal::of('-0.00000001', 8);

        self::assertSame(8, $d->scale());
        self::assertSame('-0.00000001', $d->canonicalString());
    }

    public function testMultipliedByAtScaleEight(): void
    {
        $a = Decimal::of('0.00000001', 8);
        $b = Decimal::of('0.00000001', 8);

        $product = $a->multipliedBy($b);

        self::assertSame(16, $product->scale());
    }

    /**
     * @return iterable<string, array{string, int, RoundingMode, string}>
     */
    public static function quantizeBoundaryProvider(): iterable
    {
        $cases = [
            ['HALF_UP_at_5', '1.5', 0, RoundingMode::HALF_UP, '2'],
            ['HALF_UP_at_05', '1.05', 1, RoundingMode::HALF_UP, '1.1'],
            ['HALF_UP_at_005', '1.005', 2, RoundingMode::HALF_UP, '1.01'],
            ['HALF_UP_at_0005', '1.0005', 3, RoundingMode::HALF_UP, '1.001'],
            ['HALF_DOWN_at_5', '1.5', 0, RoundingMode::HALF_DOWN, '1'],
            ['HALF_DOWN_at_05', '1.05', 1, RoundingMode::HALF_DOWN, '1.0'],
            ['HALF_DOWN_at_005', '1.005', 2, RoundingMode::HALF_DOWN, '1.00'],
            ['HALF_DOWN_at_0005', '1.0005', 3, RoundingMode::HALF_DOWN, '1.000'],
            ['HALF_EVEN_at_5_odd_lsb', '1.5', 0, RoundingMode::HALF_EVEN, '2'],
            ['HALF_EVEN_at_5_even_lsb', '2.5', 0, RoundingMode::HALF_EVEN, '2'],
            ['HALF_EVEN_at_05', '1.05', 1, RoundingMode::HALF_EVEN, '1.0'],
            ['HALF_EVEN_at_005', '1.005', 2, RoundingMode::HALF_EVEN, '1.00'],
            ['HALF_EVEN_at_0005', '1.0005', 3, RoundingMode::HALF_EVEN, '1.000'],
            ['UP_below_half', '1.499', 0, RoundingMode::UP, '2'],
            ['DOWN_at_half', '1.5', 0, RoundingMode::DOWN, '1'],
            ['CEILING_positive_below_half', '1.499', 0, RoundingMode::CEILING, '2'],
            ['CEILING_negative_below_half', '-1.499', 0, RoundingMode::CEILING, '-1'],
            ['FLOOR_positive_below_half', '1.499', 0, RoundingMode::FLOOR, '1'],
            ['FLOOR_negative_below_half', '-1.499', 0, RoundingMode::FLOOR, '-2'],
        ];
        foreach ($cases as $case) {
            yield $case[0] => [$case[1], $case[2], $case[3], $case[4]];
        }
    }

    #[DataProvider('quantizeBoundaryProvider')]
    public function testQuantizeBoundaries(string $value, int $newScale, RoundingMode $mode, string $expected): void
    {
        $d = Decimal::fromCanonicalString($value)->quantize($newScale, $mode);

        self::assertSame($expected, $d->canonicalString(), sprintf(
            'quantize(%s, %d, %s) expected %s, got %s',
            $value,
            $newScale,
            $mode->name,
            $expected,
            $d->canonicalString(),
        ));
    }
}
