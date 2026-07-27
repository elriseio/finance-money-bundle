<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Exception;

use Elrise\Finance\Bundle\Money\Exception\DomainException;
use Elrise\Finance\Bundle\Money\Exception\InvalidExternalMultiplierException;
use PHPUnit\Framework\TestCase;

final class InvalidExternalMultiplierExceptionTest extends TestCase
{
    public function testCarriesMultiplierAndCurrency(): void
    {
        $exception = new InvalidExternalMultiplierException(
            'Multiplier is zero.',
            ['external_multiplier' => '0', 'currency' => 'USD'],
            InvalidExternalMultiplierException::CODE_ZERO,
        );

        self::assertSame(
            ['external_multiplier' => '0', 'currency' => 'USD'],
            $exception->context(),
        );
        self::assertSame('ZERO', $exception->errorCode());
    }

    public function testDefaultsToZeroCode(): void
    {
        $exception = new InvalidExternalMultiplierException(
            'Multiplier is zero.',
            ['external_multiplier' => '0', 'currency' => 'USD'],
        );

        self::assertSame('ZERO', $exception->errorCode());
    }

    public function testHonoursNegativeCode(): void
    {
        $exception = new InvalidExternalMultiplierException(
            'Multiplier is negative.',
            ['external_multiplier' => '-1.5', 'currency' => 'USD'],
            InvalidExternalMultiplierException::CODE_NEGATIVE,
        );

        self::assertSame('NEGATIVE', $exception->errorCode());
    }

    public function testHonoursOverflowCode(): void
    {
        $exception = new InvalidExternalMultiplierException(
            'Multiplier overflow.',
            ['external_multiplier' => '9999999999999999', 'currency' => 'USD'],
            InvalidExternalMultiplierException::CODE_OVERFLOW,
        );

        self::assertSame('OVERFLOW', $exception->errorCode());
    }

    public function testExtendsDomainException(): void
    {
        self::assertInstanceOf(DomainException::class, new InvalidExternalMultiplierException('boom'));
    }

    public function testWithContextMergesAndPreservesCode(): void
    {
        $base = new InvalidExternalMultiplierException(
            'Multiplier is zero.',
            ['external_multiplier' => '0'],
            InvalidExternalMultiplierException::CODE_ZERO,
        );
        $enriched = $base->withContext(['currency' => 'USD', 'source' => 'AcmeProvider']);

        self::assertNotSame($base, $enriched);
        self::assertSame(
            ['external_multiplier' => '0', 'currency' => 'USD', 'source' => 'AcmeProvider'],
            $enriched->context(),
        );
        self::assertSame('ZERO', $enriched->errorCode());
    }

    public function testToArrayReturnsJsonFriendlyShape(): void
    {
        $exception = new InvalidExternalMultiplierException(
            'Multiplier is zero.',
            ['external_multiplier' => '0', 'currency' => 'USD'],
        );

        self::assertSame(
            [
                'class' => InvalidExternalMultiplierException::class,
                'message' => 'Multiplier is zero.',
                'context' => ['external_multiplier' => '0', 'currency' => 'USD'],
            ],
            $exception->toArray(),
        );
    }
}
