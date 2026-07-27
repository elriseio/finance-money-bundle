<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Exception;

use Elrise\Finance\Bundle\Money\Exception\DomainException;
use Elrise\Finance\Bundle\Money\Exception\ImmutableRegistryException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ImmutableRegistryExceptionTest extends TestCase
{
    public function testCarriesStructuredContext(): void
    {
        $exception = new ImmutableRegistryException(
            'Cannot register currency "BONUS".',
            ['code' => 'BONUS'],
        );

        self::assertSame(['code' => 'BONUS'], $exception->context());
        self::assertSame('Cannot register currency "BONUS".', $exception->getMessage());
        self::assertSame('IMMUTABLE', $exception->errorCode());
    }

    public function testDefaultsToEmptyContext(): void
    {
        $exception = new ImmutableRegistryException('Cannot register.');

        self::assertSame([], $exception->context());
        self::assertSame('IMMUTABLE', $exception->errorCode());
    }

    public function testIsARuntimeException(): void
    {
        self::assertInstanceOf(RuntimeException::class, new ImmutableRegistryException('boom'));
    }

    public function testExtendsDomainException(): void
    {
        self::assertInstanceOf(DomainException::class, new ImmutableRegistryException('boom'));
    }

    public function testWithContextMergesAndPreservesCode(): void
    {
        $base = new ImmutableRegistryException('Cannot register.', ['code' => 'BONUS']);
        $enriched = $base->withContext(['registry_class' => 'ImmutableCurrencyRegistry']);

        self::assertNotSame($base, $enriched);
        self::assertSame(
            ['code' => 'BONUS', 'registry_class' => 'ImmutableCurrencyRegistry'],
            $enriched->context(),
        );
        self::assertSame('IMMUTABLE', $enriched->errorCode());
    }

    public function testToArrayReturnsJsonFriendlyShape(): void
    {
        $exception = new ImmutableRegistryException(
            'Cannot register currency "BONUS".',
            ['code' => 'BONUS'],
        );

        self::assertSame(
            [
                'class' => ImmutableRegistryException::class,
                'message' => 'Cannot register currency "BONUS".',
                'context' => ['code' => 'BONUS'],
            ],
            $exception->toArray(),
        );
    }
}
