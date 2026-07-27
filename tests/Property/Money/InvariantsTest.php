<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Property\Money;

use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Decimal\Math;
use Elrise\Finance\Bundle\Money\Money;
use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;

final class InvariantsTest extends TestCase
{
    use TestTrait;

    public function testPlusIsAssociativeAndCommutative(): void
    {
        $this->iterations = 1000;
        $currency = Currency::custom('UNIT', 2);

        $this->forAll(
            Generators::choose(-1_000_000_000_000, 1_000_000_000_000),
            Generators::choose(-1_000_000_000_000, 1_000_000_000_000),
            Generators::choose(-1_000_000_000_000, 1_000_000_000_000),
        )->then(static function (int $first, int $second, int $third) use ($currency): void {
            $a = Money::fromMinor($first, $currency);
            $b = Money::fromMinor($second, $currency);
            $c = Money::fromMinor($third, $currency);

            self::assertSame($a->plus($b)->canonicalString(), $b->plus($a)->canonicalString(), 'Money addition is not commutative.');
            self::assertSame(
                $a->plus($b)->plus($c)->canonicalString(),
                $a->plus($b->plus($c))->canonicalString(),
                'Money addition is not associative.',
            );
        });
    }

    public function testMultipliedByZeroIsZero(): void
    {
        $this->iterations = 1000;
        $currency = Currency::custom('UNIT', 2);

        $this->forAll(Generators::choose(-1_000_000_000_000, 1_000_000_000_000))->then(
            static function (int $minor) use ($currency): void {
                $money = Money::fromMinor($minor, $currency);

                self::assertTrue($money->multipliedBy(0)->isZero(), sprintf('%s multiplied by zero was not zero.', $money->canonicalString()));
            },
        );
    }

    public function testAllocateDistributesExactly(): void
    {
        $this->iterations = 1000;
        $currency = Currency::custom('UNIT', 2);

        $this->forAll(
            Generators::choose(-1_000_000_000_000, 1_000_000_000_000),
            Generators::choose(1, 50),
        )->then(static function (int $minor, int $parts) use ($currency): void {
            $money = Money::fromMinor($minor, $currency);
            $shares = $money->allocate($parts);
            $sum = Money::zero($currency);

            foreach ($shares as $share) {
                $sum = $sum->plus($share);
            }

            self::assertCount($parts, $shares);
            self::assertSame($money->canonicalString(), $sum->canonicalString(), sprintf('allocate(%d) did not preserve %s.', $parts, $money->canonicalString()));
        });
    }

    public function testCompareAgreesWithBccomp(): void
    {
        $this->iterations = 1000;
        $currency = Currency::custom('UNIT', 2);

        $this->forAll(
            Generators::choose(-1_000_000_000_000, 1_000_000_000_000),
            Generators::choose(-1_000_000_000_000, 1_000_000_000_000),
        )->then(static function (int $leftMinor, int $rightMinor) use ($currency): void {
            $left = Money::fromMinor($leftMinor, $currency);
            $right = Money::fromMinor($rightMinor, $currency);
            $expected = Math::cmp($left->canonicalString(), $right->canonicalString());

            self::assertSame($expected, $left->compare($right), sprintf('Money comparison disagreed for %s and %s.', $left->canonicalString(), $right->canonicalString()));
        });
    }
}
