<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Money;

use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AllocateTest extends TestCase
{
    public function testAllocateReturnsExactNumberOfParts(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $total = Money::of('1.00000000', $btc);

        $parts = $total->allocate(3);

        self::assertCount(3, $parts);
    }

    public function testAllocateSumsBackToOriginal(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $total = Money::of('1.00000000', $btc);

        $parts = $total->allocate(3);

        $sum = $parts[0];
        for ($i = 1; $i < count($parts); $i++) {
            $sum = $sum->plus($parts[$i]);
        }

        self::assertTrue($total->equals($sum), sprintf(
            'Allocation of %s into 3 parts must sum to %s, got sum %s.',
            $total->canonicalString(),
            $total->canonicalString(),
            $sum->canonicalString(),
        ));
    }

    public function testAllocateDistributesResidualByLowerIndex(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $total = Money::of('0.00000010', $btc); // 10 satoshis

        $parts = $total->allocate(3);

        // 10 / 3 = 3 remainder 1; first index carries the extra satoshi.
        self::assertSame('0.00000004', $parts[0]->canonicalString());
        self::assertSame('0.00000003', $parts[1]->canonicalString());
        self::assertSame('0.00000003', $parts[2]->canonicalString());
    }

    public function testAllocateOneReturnsSingleEqualShare(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $total = Money::of('0.10000000', $btc);

        $parts = $total->allocate(1);

        self::assertCount(1, $parts);
        self::assertTrue($total->equals($parts[0]));
    }

    public function testAllocatePreservesNegativeSign(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $total = Money::of('-0.00000010', $btc);

        $parts = $total->allocate(3);

        // |total|=10, parts=3: base=3, residual=1. First index absorbs
        // the extra unit in the receiver's sign direction (-1) so the
        // result is [-4, -3, -3] satoshis = sum of -10.
        self::assertSame('-0.00000004', $parts[0]->canonicalString());
        self::assertSame('-0.00000003', $parts[1]->canonicalString());
        self::assertSame('-0.00000003', $parts[2]->canonicalString());

        $sum = $parts[0]->plus($parts[1])->plus($parts[2]);
        self::assertTrue($total->equals($sum));
    }

    public function testAllocateLargePartCountIsDeterministic(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $total = Money::of('0.00000001', $btc);

        $first = $total->allocate(7);
        $second = $total->allocate(7);

        self::assertCount(7, $first);
        self::assertCount(7, $second);

        for ($i = 0; $i < 7; $i++) {
            self::assertSame(
                $first[$i]->canonicalString(),
                $second[$i]->canonicalString(),
                sprintf('Allocation must be deterministic across calls; index %d differed.', $i),
            );
        }
    }

    public function testAllocateWithZeroScalePreservesPrecision(): void
    {
        $xof = Currency::iso('XOF');
        $total = Money::of('100', $xof);

        $parts = $total->allocate(3);

        // 100 / 3 = 33 remainder 1; first index gets 34.
        self::assertCount(3, $parts);
        self::assertSame('34', $parts[0]->canonicalString());
        self::assertSame('33', $parts[1]->canonicalString());
        self::assertSame('33', $parts[2]->canonicalString());

        $sum = $parts[0]->plus($parts[1])->plus($parts[2]);
        self::assertSame('100', $sum->canonicalString());
    }

    public function testAllocateRejectsZeroParts(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $total = Money::of('1.00000000', $btc);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Allocation parts must be at least 1');

        $total->allocate(0);
    }

    public function testAllocateRejectsNegativeParts(): void
    {
        $btc = Currency::crypto('BTC', 8);
        $total = Money::of('1.00000000', $btc);

        $this->expectException(InvalidArgumentException::class);

        $total->allocate(-3);
    }
}
