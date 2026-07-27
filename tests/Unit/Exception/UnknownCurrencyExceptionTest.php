<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Exception;

use Elrise\Finance\Bundle\Money\Exception\DomainException;
use Elrise\Finance\Bundle\Money\Exception\UnknownCurrencyException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class UnknownCurrencyExceptionTest extends TestCase
{
    public function testCarriesStructuredContext(): void
    {
        $exception = new UnknownCurrencyException(
            'Unknown currency code "XYZ".',
            ['code' => 'XYZ', 'catalogue_version' => 7],
        );

        self::assertSame(['code' => 'XYZ', 'catalogue_version' => 7], $exception->context());
        self::assertSame('Unknown currency code "XYZ".', $exception->getMessage());
        self::assertSame('NOT_FOUND', $exception->errorCode());
    }

    public function testDefaultsToEmptyContext(): void
    {
        $exception = new UnknownCurrencyException('Unknown currency.');

        self::assertSame([], $exception->context());
        self::assertSame('NOT_FOUND', $exception->errorCode());
    }

    public function testIsARuntimeException(): void
    {
        self::assertInstanceOf(RuntimeException::class, new UnknownCurrencyException('boom'));
    }

    public function testExtendsDomainException(): void
    {
        self::assertInstanceOf(DomainException::class, new UnknownCurrencyException('boom'));
    }

    public function testWithContextMergesAndPreservesCode(): void
    {
        $base = new UnknownCurrencyException('Unknown currency.', ['code' => 'XYZ']);
        $enriched = $base->withContext(['catalogue_version' => 7]);

        self::assertNotSame($base, $enriched);
        self::assertSame(['code' => 'XYZ', 'catalogue_version' => 7], $enriched->context());
        self::assertSame('NOT_FOUND', $enriched->errorCode());
    }

    public function testToArrayReturnsJsonFriendlyShape(): void
    {
        $exception = new UnknownCurrencyException(
            'Unknown currency code "XYZ".',
            ['code' => 'XYZ', 'catalogue_version' => 7],
        );

        self::assertSame(
            [
                'class' => UnknownCurrencyException::class,
                'message' => 'Unknown currency code "XYZ".',
                'context' => ['code' => 'XYZ', 'catalogue_version' => 7],
            ],
            $exception->toArray(),
        );
    }
}
