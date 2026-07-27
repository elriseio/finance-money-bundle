<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Decimal;

use Elrise\Finance\Bundle\Money\Decimal\Math;
use Elrise\Finance\Bundle\Money\Decimal\RoundingMode;
use Elrise\Finance\Bundle\Money\Exception\DivisionByZeroException;
use PHPUnit\Framework\TestCase;

final class MathTest extends TestCase
{
    public function testAddUsesBcMath(): void
    {
        self::assertSame('3.50', Math::add('1.25', '2.25', 2));
    }

    public function testSubUsesBcMath(): void
    {
        self::assertSame('1.50', Math::sub('3.00', '1.50', 2));
    }

    public function testMulUsesBcMath(): void
    {
        self::assertSame('6.7500', Math::mul('2.50', '2.70', 4));
    }

    public function testDivUsesBcMath(): void
    {
        self::assertSame('2.50', Math::div('10.00', '4.00', 2));
    }

    public function testDivRejectsZeroDivisor(): void
    {
        $this->expectException(DivisionByZeroException::class);

        Math::div('1.0', '0', 2);
    }

    public function testCmpReturnsNegativeZeroPositive(): void
    {
        self::assertSame(-1, Math::cmp('1.0', '2.0'));
        self::assertSame(0, Math::cmp('1.0', '1.0'));
        self::assertSame(1, Math::cmp('2.0', '1.0'));
    }

    public function testQuantizeScaleUpPadsWithZeros(): void
    {
        self::assertSame('1.5000', Math::quantize('1.5', 4, RoundingMode::HALF_UP));
    }

    public function testQuantizeScaleDownHalfUp(): void
    {
        self::assertSame('1.24', Math::quantize('1.235', 2, RoundingMode::HALF_UP));
    }

    public function testQuantizeScaleDownHalfEven(): void
    {
        self::assertSame('2', Math::quantize('2.5', 0, RoundingMode::HALF_EVEN));
        self::assertSame('4', Math::quantize('3.5', 0, RoundingMode::HALF_EVEN));
    }

    public function testQuantizeScaleDownHalfDown(): void
    {
        self::assertSame('2', Math::quantize('2.5', 0, RoundingMode::HALF_DOWN));
    }

    public function testQuantizeScaleDownDownMode(): void
    {
        self::assertSame('2', Math::quantize('2.999', 0, RoundingMode::DOWN));
    }

    public function testQuantizeScaleDownUpMode(): void
    {
        self::assertSame('3', Math::quantize('2.001', 0, RoundingMode::UP));
    }

    public function testQuantizeScaleDownCeiling(): void
    {
        self::assertSame('3', Math::quantize('2.001', 0, RoundingMode::CEILING));
        self::assertSame('-2', Math::quantize('-2.001', 0, RoundingMode::CEILING));
    }

    public function testQuantizeScaleDownFloor(): void
    {
        self::assertSame('2', Math::quantize('2.999', 0, RoundingMode::FLOOR));
        self::assertSame('-3', Math::quantize('-2.001', 0, RoundingMode::FLOOR));
    }

    public function testQuantizeAtHalfStepWithThreeDecimals(): void
    {
        self::assertSame('1.24', Math::quantize('1.235', 2, RoundingMode::HALF_UP));
        self::assertSame('1.24', Math::quantize('1.235', 2, RoundingMode::HALF_EVEN));
        self::assertSame('1.23', Math::quantize('1.235', 2, RoundingMode::HALF_DOWN));
    }

    public function testPowerOfTen(): void
    {
        self::assertSame('1', Math::powerOfTen(0));
        self::assertSame('10', Math::powerOfTen(1));
        self::assertSame('100000', Math::powerOfTen(5));
    }

    public function testScaleOf(): void
    {
        self::assertSame(0, Math::scaleOf('123'));
        self::assertSame(2, Math::scaleOf('1.23'));
        self::assertSame(4, Math::scaleOf('-0.0001'));
    }

    public function testIsZeroString(): void
    {
        self::assertTrue(Math::isZeroString('0'));
        self::assertTrue(Math::isZeroString('0.000'));
        self::assertTrue(Math::isZeroString('-0.00'));
        self::assertFalse(Math::isZeroString('0.01'));
        self::assertFalse(Math::isZeroString('1'));
    }

    public function testIsNegativeString(): void
    {
        self::assertTrue(Math::isNegativeString('-1'));
        self::assertTrue(Math::isNegativeString('-0.5'));
        self::assertFalse(Math::isNegativeString('0'));
        self::assertFalse(Math::isNegativeString('1'));
    }

    public function testIsBcMathAvailableReturnsTrueWhenLoaded(): void
    {
        self::assertTrue(Math::isBcMathAvailable());
    }

    public function testStripTrailingZeros(): void
    {
        self::assertSame('1.5', Math::stripTrailingZeros('1.500', 3));
        self::assertSame('2', Math::stripTrailingZeros('2.00', 2));
        self::assertSame('0', Math::stripTrailingZeros('0.00', 2));
        self::assertSame('-1.5', Math::stripTrailingZeros('-1.500', 3));
    }
}
