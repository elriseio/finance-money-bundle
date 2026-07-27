<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Property\Money;

use Eris\Generators;
use Eris\TestTrait;
use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Money;
use PHPUnit\Framework\TestCase;

// phpcs:disable PSR1.Files.SideEffects
if (!class_exists(Generators::class, false)) {
    require_once __DIR__ . '/../Decimal/ErisAutoloader.php';
}
// phpcs:enable PSR1.Files.SideEffects

final class MoneyPropertyTest extends TestCase
{
    use TestTrait;

    public function testPlusIsCommutative(): void
    {
        $this->iterations = 100;
        $usd = Currency::iso('USD');

        $this->forAll(
            Generators::choose(-1_000_000, 1_000_000),
            Generators::choose(-1_000_000, 1_000_000),
        )
            ->then(static function (int $leftMinor, int $rightMinor) use ($usd): void {
                $left = Money::fromMinor($leftMinor, $usd);
                $right = Money::fromMinor($rightMinor, $usd);

                $forward = $left->plus($right)->canonicalString();
                $backward = $right->plus($left)->canonicalString();

                self::assertSame(
                    $forward,
                    $backward,
                    sprintf(
                        'plus must be commutative at scale 2: %s + %s != %s + %s',
                        $left->canonicalString(),
                        $right->canonicalString(),
                        $right->canonicalString(),
                        $left->canonicalString(),
                    ),
                );
            });
    }

    public function testPlusIsAssociative(): void
    {
        $this->iterations = 100;
        $usd = Currency::iso('USD');

        $this->forAll(
            Generators::choose(-100_000, 100_000),
            Generators::choose(-100_000, 100_000),
            Generators::choose(-100_000, 100_000),
        )
            ->then(static function (int $a, int $b, int $c) use ($usd): void {
                $a1 = Money::fromMinor($a, $usd);
                $b1 = Money::fromMinor($b, $usd);
                $c1 = Money::fromMinor($c, $usd);

                $left = $a1->plus($b1)->plus($c1)->canonicalString();
                $right = $a1->plus($b1->plus($c1))->canonicalString();

                self::assertSame(
                    $left,
                    $right,
                    sprintf(
                        'plus must be associative at scale 2: (%s + %s) + %s != %s + (%s + %s)',
                        $a1->canonicalString(),
                        $b1->canonicalString(),
                        $c1->canonicalString(),
                        $a1->canonicalString(),
                        $b1->canonicalString(),
                        $c1->canonicalString(),
                    ),
                );
            });
    }

    public function testMinusIsInverseOfPlusAtEqualScale(): void
    {
        $this->iterations = 100;
        $usd = Currency::iso('USD');

        $this->forAll(
            Generators::choose(-1_000_000, 1_000_000),
            Generators::choose(-1_000_000, 1_000_000),
        )
            ->then(static function (int $leftMinor, int $rightMinor) use ($usd): void {
                $left = Money::fromMinor($leftMinor, $usd);
                $right = Money::fromMinor($rightMinor, $usd);

                // (left - right) + right === left
                $result = $left->minus($right)->plus($right);

                self::assertSame(
                    $left->canonicalString(),
                    $result->canonicalString(),
                    sprintf(
                        '(a - b) + b must equal a: a=%s, b=%s, got=%s',
                        $left->canonicalString(),
                        $right->canonicalString(),
                        $result->canonicalString(),
                    ),
                );
            });
    }

    public function testMultipliedByZeroIsZero(): void
    {
        $this->iterations = 50;
        $usd = Currency::iso('USD');

        $this->forAll(
            Generators::choose(-1_000_000, 1_000_000),
        )
            ->then(static function (int $minor) use ($usd): void {
                $money = Money::fromMinor($minor, $usd);

                $result = $money->multipliedBy('0');

                self::assertTrue(
                    $result->isZero(),
                    sprintf('multipliedBy(0) must be zero: %s * 0 = %s', $money->canonicalString(), $result->canonicalString()),
                );
            });
    }

    public function testMultipliedByOneIsIdentity(): void
    {
        $this->iterations = 50;
        $usd = Currency::iso('USD');

        $this->forAll(
            Generators::choose(-1_000_000, 1_000_000),
        )
            ->then(static function (int $minor) use ($usd): void {
                $money = Money::fromMinor($minor, $usd);

                $result = $money->multipliedBy(1);

                self::assertSame(
                    $money->canonicalString(),
                    $result->canonicalString(),
                    sprintf(
                        'multipliedBy(1) must be identity: %s -> %s',
                        $money->canonicalString(),
                        $result->canonicalString(),
                    ),
                );
            });
    }

    public function testAllocateDistributesExactly(): void
    {
        $this->iterations = 50;
        $usd = Currency::iso('USD');

        $this->forAll(
            Generators::choose(1, 10_000), // minor total
            Generators::choose(1, 50),     // parts
        )
            ->then(static function (int $totalMinor, int $parts) use ($usd): void {
                $total = Money::fromMinor($totalMinor, $usd);
                $shares = $total->allocate($parts);

                self::assertCount($parts, $shares);

                $sum = $shares[0];
                for ($i = 1; $i < $parts; $i++) {
                    $sum = $sum->plus($shares[$i]);
                }

                self::assertSame(
                    $total->canonicalString(),
                    $sum->canonicalString(),
                    sprintf(
                        'allocate(%d) of %s must sum to %s, got %s',
                        $parts,
                        $total->canonicalString(),
                        $total->canonicalString(),
                        $sum->canonicalString(),
                    ),
                );
            });
    }

    public function testCompareAgreesWithBccompOfCanonicalStrings(): void
    {
        $this->iterations = 100;
        $usd = Currency::iso('USD');

        $this->forAll(
            Generators::choose(-1_000_000, 1_000_000),
            Generators::choose(-1_000_000, 1_000_000),
        )
            ->then(static function (int $leftMinor, int $rightMinor) use ($usd): void {
                $left = Money::fromMinor($leftMinor, $usd);
                $right = Money::fromMinor($rightMinor, $usd);

                $expected = bccomp($left->canonicalString(), $right->canonicalString(), 2);
                $actual = $left->compare($right);

                self::assertSame(
                    $expected,
                    $actual,
                    sprintf(
                        'compare(%s, %s) expected %d, got %d',
                        $left->canonicalString(),
                        $right->canonicalString(),
                        $expected,
                        $actual,
                    ),
                );
            });
    }
}
