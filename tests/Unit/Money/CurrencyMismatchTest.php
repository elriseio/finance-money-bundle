<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Money;

use Elrise\Finance\Bundle\Money\Currency\Currency;
use Elrise\Finance\Bundle\Money\Exception\CurrencyMismatchException;
use Elrise\Finance\Bundle\Money\Money;
use PHPUnit\Framework\TestCase;

final class CurrencyMismatchTest extends TestCase
{
    public function testPlusRaisesCurrencyMismatchException(): void
    {
        $a = Money::of('100.00', Currency::iso('USD'));
        $b = Money::of('100.00', Currency::iso('EUR'));

        try {
            $a->plus($b);
            self::fail('Expected CurrencyMismatchException.');
        } catch (CurrencyMismatchException $e) {
            self::assertSame('MISMATCH', $e->errorCode());
            self::assertSame('USD', $e->context()['code_from']);
            self::assertSame('EUR', $e->context()['code_to']);
        }
    }

    public function testMinusRaisesCurrencyMismatchException(): void
    {
        $a = Money::of('100.00', Currency::iso('USD'));
        $b = Money::of('100.00', Currency::iso('GBP'));

        try {
            $a->minus($b);
            self::fail('Expected CurrencyMismatchException.');
        } catch (CurrencyMismatchException $e) {
            self::assertSame('USD', $e->context()['code_from']);
            self::assertSame('GBP', $e->context()['code_to']);
        }
    }

    public function testModRaisesCurrencyMismatchException(): void
    {
        $a = Money::of('100.00', Currency::iso('USD'));
        $b = Money::of('30.00', Currency::iso('EUR'));

        try {
            $a->mod($b);
            self::fail('Expected CurrencyMismatchException.');
        } catch (CurrencyMismatchException $e) {
            self::assertSame('USD', $e->context()['code_from']);
            self::assertSame('EUR', $e->context()['code_to']);
        }
    }

    public function testCompareRaisesCurrencyMismatchException(): void
    {
        $a = Money::of('100.00', Currency::iso('USD'));
        $b = Money::of('100.00', Currency::iso('JPY'));

        try {
            $a->compare($b);
            self::fail('Expected CurrencyMismatchException.');
        } catch (CurrencyMismatchException $e) {
            self::assertSame('USD', $e->context()['code_from']);
            self::assertSame('JPY', $e->context()['code_to']);
        }
    }

    public function testSameScaleAcrossDifferentCurrenciesStillMismatches(): void
    {
        // USD and XOF both have scale 2 (USD) and 0 (XOF). Even if
        // amounts happen to be the same canonical string, the codes
        // differ and the contract must reject the operation.
        $usd = Money::of('100.00', Currency::iso('USD'));
        $xof = Money::of('100', Currency::iso('XOF'));

        $this->expectException(CurrencyMismatchException::class);

        $usd->plus($xof);
    }
}
