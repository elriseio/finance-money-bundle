<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Property\Decimal;

use Elrise\Finance\Bundle\Money\Decimal\Decimal;
use Elrise\Finance\Bundle\Money\Decimal\Math;
use Elrise\Finance\Bundle\Money\Decimal\RoundingMode;
use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;

final class InvariantsTest extends TestCase
{
    use TestTrait;

    public function testPlusAndMinusAreInverses(): void
    {
        $this->iterations = 1000;

        $this->forAll(
            Generators::choose(-1_000_000_000_000, 1_000_000_000_000),
            Generators::choose(-1_000_000_000_000, 1_000_000_000_000),
            Generators::choose(0, 8),
        )->then(static function (int $leftMinor, int $rightMinor, int $scale): void {
            $left = Decimal::fromMinor($leftMinor, $scale);
            $right = Decimal::fromMinor($rightMinor, $scale);
            $actual = $left->plus($right)->minus($right);

            self::assertSame(
                $left->canonicalString(),
                $actual->canonicalString(),
                sprintf('Seeded inverse failed at scale %d for %s and %s.', $scale, $left->canonicalString(), $right->canonicalString()),
            );
        });
    }

    public function testQuantizeHalfUpMatchesBcaddBias(): void
    {
        $this->iterations = 1000;

        $this->forAll(
            Generators::choose(0, 1_000_000_000_000),
            Generators::choose(0, 99),
        )->then(static function (int $whole, int $fraction): void {
            $value = sprintf('%d.%02d', $whole, $fraction);
            $expected = Math::add($value, '0.5', 0);
            $actual = Math::quantize($value, 0, RoundingMode::HALF_UP);

            self::assertSame($expected, $actual, sprintf('HALF_UP mismatch for %s.', $value));
        });
    }

    public function testCanonicalStringRoundTrips(): void
    {
        $this->iterations = 1000;

        $this->forAll(
            Generators::choose(-1_000_000_000_000, 1_000_000_000_000),
            Generators::choose(0, 8),
        )->then(static function (int $minor, int $scale): void {
            $canonical = Decimal::fromMinor($minor, $scale)->canonicalString();
            $actual = Decimal::fromCanonicalString($canonical)->canonicalString();

            self::assertSame($canonical, $actual, sprintf('Canonical round-trip failed for %s.', $canonical));
        });
    }
}
