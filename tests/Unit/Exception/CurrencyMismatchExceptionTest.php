<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Exception;

use Elrise\Finance\Bundle\Money\Exception\CurrencyMismatchException;
use Elrise\Finance\Bundle\Money\Exception\DomainException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CurrencyMismatchExceptionTest extends TestCase
{
    public function testCarriesStructuredContext(): void
    {
        $exception = new CurrencyMismatchException(
            'Currency mismatch: USD vs EUR.',
            ['code_from' => 'USD', 'code_to' => 'EUR'],
        );

        self::assertSame(['code_from' => 'USD', 'code_to' => 'EUR'], $exception->context());
        self::assertSame('Currency mismatch: USD vs EUR.', $exception->getMessage());
        self::assertSame('MISMATCH', $exception->errorCode());
    }

    public function testDefaultsToEmptyContext(): void
    {
        $exception = new CurrencyMismatchException('Currency mismatch.');

        self::assertSame([], $exception->context());
        self::assertSame('MISMATCH', $exception->errorCode());
    }

    public function testIsARuntimeException(): void
    {
        self::assertInstanceOf(RuntimeException::class, new CurrencyMismatchException('boom'));
    }

    public function testExtendsDomainException(): void
    {
        self::assertInstanceOf(DomainException::class, new CurrencyMismatchException('boom'));
    }

    public function testWithContextReturnsImmutableCopy(): void
    {
        $base = new CurrencyMismatchException('mismatch', ['code_from' => 'USD']);
        $enriched = $base->withContext(['code_to' => 'EUR', 'attempt' => 2]);

        self::assertNotSame($base, $enriched);
        self::assertSame(['code_from' => 'USD'], $base->context());
        self::assertSame(
            ['code_from' => 'USD', 'code_to' => 'EUR', 'attempt' => 2],
            $enriched->context(),
        );
        self::assertSame('MISMATCH', $enriched->errorCode());
    }

    public function testWithContextOverridesExistingKeys(): void
    {
        $base = new CurrencyMismatchException('mismatch', ['code_from' => 'USD']);
        $overridden = $base->withContext(['code_from' => 'EUR']);

        self::assertSame(['code_from' => 'EUR'], $overridden->context());
    }

    public function testToArrayReturnsJsonFriendlyShape(): void
    {
        $exception = new CurrencyMismatchException(
            'Currency mismatch: USD vs EUR.',
            ['code_from' => 'USD', 'code_to' => 'EUR'],
        );

        self::assertSame(
            [
                'class' => CurrencyMismatchException::class,
                'message' => 'Currency mismatch: USD vs EUR.',
                'context' => ['code_from' => 'USD', 'code_to' => 'EUR'],
            ],
            $exception->toArray(),
        );
    }

    public function testAcceptsPreviousThrowable(): void
    {
        $previous = new \RuntimeException('upstream');
        $exception = new CurrencyMismatchException('mismatch', [], $previous);

        self::assertSame($previous, $exception->getPrevious());
    }
}
