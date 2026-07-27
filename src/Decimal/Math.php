<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Decimal;

use Elrise\Finance\Bundle\Money\Exception\BcmMathUnavailableException;
use Elrise\Finance\Bundle\Money\Exception\DivisionByZeroException;
use Elrise\Finance\Bundle\Money\Exception\InvalidAmountException;

/**
 * Thin BCMath facade.
 *
 * All public methods accept canonical string operands and an int scale.
 * No method is allowed to round-trip through PHP float. When the
 * ext-bcmath extension is unavailable the facade throws a
 * `DomainException` (the canonical bundle exception base) on the
 * first call.
 */
final class Math
{
    private static ?bool $bcmathAvailable = null;

    public static function add(string $left, string $right, int $scale): string
    {
        self::assertBcMath();
        self::assertNumericString($left);
        self::assertNumericString($right);

        return bcadd($left, $right, $scale);
    }

    public static function sub(string $left, string $right, int $scale): string
    {
        self::assertBcMath();
        self::assertNumericString($left);
        self::assertNumericString($right);

        return bcsub($left, $right, $scale);
    }

    public static function mul(string $left, string $right, int $scale): string
    {
        self::assertBcMath();
        self::assertNumericString($left);
        self::assertNumericString($right);

        return bcmul($left, $right, $scale);
    }

    public static function div(string $left, string $right, int $scale): string
    {
        self::assertBcMath();
        self::assertNumericString($left);
        self::assertNumericString($right);

        if (self::isZeroString($right)) {
            throw new DivisionByZeroException('Division by zero.');
        }

        return bcdiv($left, $right, $scale);
    }

    /**
     * Compare two numeric strings.
     *
     * @return int -1 when $left < $right, 0 when equal, 1 when $left > $right
     */
    public static function cmp(string $left, string $right): int
    {
        self::assertBcMath();
        self::assertNumericString($left);
        self::assertNumericString($right);

        return bccomp($left, $right, max(self::scaleOf($left), self::scaleOf($right)));
    }

    /**
     * Quantize a numeric string to the given scale using the given rounding mode.
     *
     * Implementation: we compute the truncated value at the target scale
     * using BCMath's truncating division semantics, then look at the
     * "lost" digits to decide whether to add 1 to the truncated value.
     * The decision uses the half-step and parity logic per mode; the
     * per-mode bias is applied as a BCMath addition so the truncation is
     * exact at the target scale.
     */
    public static function quantize(string $value, int $scale, RoundingMode $mode): string
    {
        self::assertBcMath();
        self::assertNumericString($value);

        $current = self::scaleOf($value);
        if ($current === $scale) {
            return $value;
        }

        if ($current < $scale) {
            $diff = $scale - $current;
            $sign = self::isNegativeString($value) ? '-' : '';
            $unsigned = $sign === '-' ? substr($value, 1) : $value;
            $unsigned = str_replace('.', '', $unsigned);
            $unsigned = str_pad($unsigned, strlen($unsigned) + $diff, '0');
            $dotPos = strlen($unsigned) - $scale;
            $result = substr($unsigned, 0, $dotPos) . '.' . substr($unsigned, $dotPos);
            if ($sign === '-' && !self::isZeroString($result)) {
                return '-' . $result;
            }

            return $result;
        }

        if ($mode === RoundingMode::HALF_UP) {
            $bias = self::halfUpBias($scale);
            self::assertNumericString($bias);

            return bcadd($value, $bias, $scale);
        }

        $truncated = bcadd($value, '0', $scale);
        $truncatedUnsigned = self::isNegativeString($truncated) ? substr($truncated, 1) : $truncated;
        $lostFraction = self::lostFraction($value, $current, $scale);

        $shouldRoundUp = self::shouldRoundUp($mode, $value, $truncatedUnsigned, $lostFraction, $current, $scale);
        if (!$shouldRoundUp) {
            return $truncated;
        }

        $inc = self::unitIncrement($scale);
        self::assertNumericString($inc);
        if (self::isNegativeString($value)) {
            $negInc = self::negate($inc);
            self::assertNumericString($negInc);

            return bcadd($truncated, $negInc, $scale);
        }

        return bcadd($truncated, $inc, $scale);
    }

    private static function unitIncrement(int $scale): string
    {
        if ($scale === 0) {
            return '1';
        }

        return '0.' . str_repeat('0', $scale - 1) . '1';
    }

    private static function halfUpBias(int $scale): string
    {
        if ($scale === 0) {
            return '0.5';
        }

        return '0.' . str_repeat('0', $scale) . '5';
    }

    /**
     * @return array{0: int, 1: int} tuple [lost_digit_at_half, full_lost_count]
     * The first element is the digit at the half-step boundary; the
     * second is the count of non-zero digits beyond the half-step.
     */
    private static function lostFraction(string $value, int $currentScale, int $targetScale): array
    {
        $unsigned = self::isNegativeString($value) ? substr($value, 1) : $value;
        $dot = strpos($unsigned, '.');
        $digits = $dot === false ? $unsigned : substr($unsigned, 0, $dot) . substr($unsigned, $dot + 1);
        $totalDigits = strlen($digits);

        $lostAtHalf = 0;
        $lostCount = 0;
        if ($currentScale > $targetScale) {
            $lostSize = $currentScale - $targetScale;
            $halfStepIndex = $totalDigits - $lostSize;
            $lostAtHalf = ord($digits[$halfStepIndex]) - 48;
            for ($i = $halfStepIndex + 1; $i < $totalDigits; $i++) {
                if (ord($digits[$i]) - 48 !== 0) {
                    $lostCount++;
                }
            }
        }

        return [$lostAtHalf, $lostCount];
    }

    /**
     * @param array{0: int, 1: int} $lostFraction
     */
    private static function shouldRoundUp(
        RoundingMode $mode,
        string $value,
        string $truncatedUnsigned,
        array $lostFraction,
        int $currentScale,
        int $targetScale,
    ): bool
    {
        [$lostAtHalf, $lostCount] = $lostFraction;
        $isZero = self::isZeroString($truncatedUnsigned);
        $neg = self::isNegativeString($value);

        if ($lostAtHalf === 0 && $lostCount === 0) {
            return false;
        }

        return match ($mode) {
            RoundingMode::HALF_UP => $lostAtHalf >= 5,
            RoundingMode::HALF_DOWN => $lostAtHalf > 5 || ($lostAtHalf === 5 && $lostCount > 0),
            RoundingMode::HALF_EVEN => self::shouldRoundHalfEven($lostAtHalf, $lostCount, $truncatedUnsigned, $targetScale),
            RoundingMode::UP => !$isZero,
            RoundingMode::DOWN => false,
            RoundingMode::CEILING => !$neg && !$isZero,
            RoundingMode::FLOOR => $neg && !$isZero,
        };
    }

    private static function shouldRoundHalfEven(int $lostAtHalf, int $lostCount, string $truncatedUnsigned, int $targetScale): bool
    {
        if ($lostAtHalf > 5 || ($lostAtHalf === 5 && $lostCount > 0)) {
            return true;
        }

        if ($lostAtHalf < 5) {
            return false;
        }

        $lsb = self::lsbDigit($truncatedUnsigned, $targetScale);
        if ($lsb === 0) {
            return false;
        }

        return $lsb % 2 === 1;
    }

    private static function lsbDigit(string $unsigned, int $targetScale): int
    {
        $dot = strpos($unsigned, '.');
        $digits = $dot === false ? $unsigned : substr($unsigned, 0, $dot) . substr($unsigned, $dot + 1);
        $len = strlen($digits);
        if ($len === 0) {
            return 0;
        }

        return ord($digits[$len - 1]) - 48;
    }

    private static function negate(string $value): string
    {
        if (self::isZeroString($value)) {
            return $value;
        }
        if (self::isNegativeString($value)) {
            return substr($value, 1);
        }

        return '-' . $value;
    }

    /**
     * @param int<0, max> $exponent
     */
    public static function powerOfTen(int $exponent): string
    {
        if ($exponent === 0) {
            return '1';
        }

        $result = '1';
        for ($i = 0; $i < $exponent; $i++) {
            $result = $result . '0';
        }

        return $result;
    }

    public static function scaleOf(string $value): int
    {
        $dot = strpos($value, '.');
        if ($dot === false) {
            return 0;
        }

        return strlen($value) - $dot - 1;
    }

    public static function isBcMathAvailable(): bool
    {
        if (self::$bcmathAvailable !== null) {
            return self::$bcmathAvailable;
        }

        self::$bcmathAvailable = function_exists('bcadd')
            && function_exists('bcsub')
            && function_exists('bcmul')
            && function_exists('bcdiv')
            && function_exists('bccomp');

        return self::$bcmathAvailable;
    }

    public static function isZeroString(string $value): bool
    {
        $stripped = ltrim($value, '+-');
        $stripped = str_replace('.', '', $stripped);
        $stripped = ltrim($stripped, '0');

        return $stripped === '';
    }

    public static function isNegativeString(string $value): bool
    {
        return $value !== '' && $value[0] === '-';
    }

    public static function stripTrailingZeros(string $value, int $originalScale): string
    {
        if ($originalScale === 0) {
            return $value;
        }

        $neg = self::isNegativeString($value);
        $unsigned = $neg ? substr($value, 1) : $value;

        if (strpos($unsigned, '.') === false) {
            return $value;
        }

        $unsigned = rtrim($unsigned, '0');
        $unsigned = rtrim($unsigned, '.');

        if ($unsigned === '') {
            $unsigned = '0';
        }

        return $neg ? '-' . $unsigned : $unsigned;
    }

    private static function assertBcMath(): void
    {
        if (!self::isBcMathAvailable()) {
            throw new BcmMathUnavailableException(
                'ext-bcmath is required for the decimal arithmetic engine.',
            );
        }
    }

    /**
     * @phpstan-assert numeric-string $value
     */
    private static function assertNumericString(string $value): void
    {
        if (!is_numeric($value)) {
            throw new InvalidAmountException(
                sprintf('Expected a numeric string, got "%s".', $value),
                ['input_type' => 'numeric_string', 'value_hash' => hash('sha256', $value)],
                InvalidAmountException::CODE_NON_NUMERIC,
            );
        }
    }
}
