<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Exception;

use Elrise\Finance\Bundle\Money\Exception\DomainException;
use Elrise\Finance\Bundle\Money\Exception\FundConversionOverflowException;
use PHPUnit\Framework\TestCase;

final class FundConversionOverflowExceptionTest extends TestCase
{
    public function testCarriesCurrencyAndAttemptedMinor(): void
    {
        $exception = new FundConversionOverflowException(
            'Minor-unit count overflows 64-bit integer.',
            ['currency' => 'BTC', 'attempted_minor' => '9999999999999999999'],
        );

        self::assertSame(
            ['currency' => 'BTC', 'attempted_minor' => '9999999999999999999'],
            $exception->context(),
        );
        self::assertSame('INT_OVERFLOW', $exception->errorCode());
    }

    public function testEmptyContextIsAccepted(): void
    {
        $exception = new FundConversionOverflowException('Overflow.');

        self::assertSame([], $exception->context());
        self::assertSame('INT_OVERFLOW', $exception->errorCode());
    }

    public function testExtendsDomainException(): void
    {
        self::assertInstanceOf(DomainException::class, new FundConversionOverflowException('boom'));
    }

    public function testWithContextMergesAndPreservesCode(): void
    {
        $base = new FundConversionOverflowException('Overflow.');
        $enriched = $base->withContext(['currency' => 'BTC', 'attempted_minor' => '1']);

        self::assertNotSame($base, $enriched);
        self::assertSame(
            ['currency' => 'BTC', 'attempted_minor' => '1'],
            $enriched->context(),
        );
        self::assertSame('INT_OVERFLOW', $enriched->errorCode());
    }

    public function testToArrayReturnsJsonFriendlyShape(): void
    {
        $exception = new FundConversionOverflowException(
            'Overflow.',
            ['currency' => 'BTC', 'attempted_minor' => '1'],
        );

        self::assertSame(
            [
                'class' => FundConversionOverflowException::class,
                'message' => 'Overflow.',
                'context' => ['currency' => 'BTC', 'attempted_minor' => '1'],
            ],
            $exception->toArray(),
        );
    }
}
