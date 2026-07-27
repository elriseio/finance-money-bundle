<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Property\Decimal;

use Eris\Generators;
use Eris\TestTrait;
use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use Elrise\Finance\Bundle\Money\Decimal\Math;
use Elrise\Finance\Bundle\Money\Decimal\RoundingMode;
use PHPUnit\Framework\TestCase;

// phpcs:disable PSR1.Files.SideEffects
if (!class_exists(Generators::class, false)) {
    require_once __DIR__ . '/ErisAutoloader.php';
}
// phpcs:enable PSR1.Files.SideEffects

final class DecimalPropertyTest extends TestCase
{
    use TestTrait;

    public function testPlusAndMinusAreInversesAtEqualScale(): void
    {
        $this->iterations = 100;

        $this->forAll(
            Generators::choose(-1_000_000, 1_000_000),
            Generators::choose(-1_000_000, 1_000_000),
            Generators::choose(0, 8),
        )
            ->then(static function (int $leftMinor, int $rightMinor, int $scale): void {
                $left = Decimal::fromMinor($leftMinor, $scale);
                $right = Decimal::fromMinor($rightMinor, $scale);

                $expected = Decimal::zero($scale);
                $actual = $left->plus($right)->minus($right)->minus($left);

                self::assertSame(
                    $expected->canonicalString(),
                    $actual->canonicalString(),
                    sprintf(
                        'plus/minus inverse at scale %d failed for left=%s right=%s',
                        $scale,
                        $left->canonicalString(),
                        $right->canonicalString(),
                    ),
                );
            });
    }

    public function testQuantizeHalfUpMatchesBcaddBias(): void
    {
        $this->iterations = 50;

        $this->forAll(
            Generators::choose(-10_000, 10_000),
        )
            ->then(static function (int $minor): void {
                $value = self::bcmathString($minor);
                $expected = bcadd($value, '0.5', 0);
                $actual = Math::quantize($value, 0, RoundingMode::HALF_UP);

                self::assertSame($expected, $actual, sprintf('quantize(0, HALF_UP) mismatch for %s', $value));
            });
    }

    public function testFromCanonicalStringRoundTrips(): void
    {
        $this->iterations = 50;

        $this->forAll(
            Generators::choose(-1_000_000, 1_000_000),
            Generators::choose(0, 8),
        )
            ->then(static function (int $intPart, int $scale): void {
                $frac = self::randomFraction($scale);
                $sign = $intPart < 0 ? '-' : '';
                $absInt = abs($intPart);
                $string = $sign . $absInt . ($scale > 0 ? '.' . $frac : '');
                if ($string === '-0') {
                    $string = '0';
                }

                $d = Decimal::fromCanonicalString($string);

                self::assertSame($string, $d->canonicalString(), sprintf('round-trip mismatch for %s', $string));
            });
    }

    private static function bcmathString(int $minor): string
    {
        if ($minor === 0) {
            return '0';
        }
        $abs = abs($minor);
        $whole = intdiv($abs, 100);
        $frac = $abs % 100;
        $sign = $minor < 0 ? '-' : '';

        return sprintf('%s%d.%02d', $sign, $whole, $frac);
    }

    private static function randomFraction(int $scale): string
    {
        if ($scale === 0) {
            return '';
        }
        $max = 10 ** $scale;
        $value = random_int(0, $max - 1);

        return str_pad((string) $value, $scale, '0', STR_PAD_LEFT);
    }
}
