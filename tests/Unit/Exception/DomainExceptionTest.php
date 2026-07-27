<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Exception;

use Elrise\Finance\Bundle\Money\Exception\CurrencyMismatchException;
use Elrise\Finance\Bundle\Money\Exception\DomainException;
use Elrise\Finance\Bundle\Money\Exception\InvalidAmountException;
use PHPUnit\Framework\TestCase;

/**
 * Cross-cutting contract tests for the {@see DomainException} base
 * class, exercised through concrete subclasses so the abstract surface
 * stays covered.
 */
final class DomainExceptionTest extends TestCase
{
    public function testContextDefaultsToEmptyArray(): void
    {
        $exception = new CurrencyMismatchException('boom');

        self::assertSame([], $exception->context());
    }

    public function testConstructorAcceptsStructuredContext(): void
    {
        $exception = new CurrencyMismatchException(
            'boom',
            ['code_from' => 'USD', 'code_to' => 'EUR'],
        );

        self::assertSame(['code_from' => 'USD', 'code_to' => 'EUR'], $exception->context());
    }

    public function testConstructorAcceptsPreviousThrowable(): void
    {
        $previous = new \RuntimeException('upstream');
        $exception = new CurrencyMismatchException('boom', [], $previous);

        self::assertSame($previous, $exception->getPrevious());
    }

    public function testWithContextReturnsNewInstance(): void
    {
        $base = new CurrencyMismatchException('boom', ['code_from' => 'USD']);

        self::assertNotSame($base, $base->withContext(['code_to' => 'EUR']));
    }

    public function testWithContextMergesExtraOverBase(): void
    {
        $base = new CurrencyMismatchException('boom', ['code_from' => 'USD']);
        $merged = $base->withContext(['code_to' => 'EUR', 'attempt' => 1]);

        self::assertSame(
            ['code_from' => 'USD', 'code_to' => 'EUR', 'attempt' => 1],
            $merged->context(),
        );
    }

    public function testWithContextOverrideIsLastWriteWins(): void
    {
        $base = new CurrencyMismatchException('boom', ['code_from' => 'USD']);
        $overridden = $base->withContext(['code_from' => 'EUR']);

        self::assertSame(['code_from' => 'EUR'], $overridden->context());
    }

    public function testToArrayReturnsClassMessageContext(): void
    {
        $exception = new CurrencyMismatchException(
            'boom',
            ['code_from' => 'USD', 'code_to' => 'EUR'],
        );

        $payload = $exception->toArray();

        self::assertSame(CurrencyMismatchException::class, $payload['class']);
        self::assertSame('boom', $payload['message']);
        self::assertSame(['code_from' => 'USD', 'code_to' => 'EUR'], $payload['context']);
    }

    public function testFinalSubclassesCannotBeExtended(): void
    {
        $reflection = new \ReflectionClass(CurrencyMismatchException::class);

        self::assertTrue($reflection->isFinal(), 'CurrencyMismatchException must be final.');
    }

    public function testAllConcreteExceptionsAreFinal(): void
    {
        $classes = [
            CurrencyMismatchException::class,
            InvalidAmountException::class,
        ];

        foreach ($classes as $class) {
            $reflection = new \ReflectionClass($class);
            self::assertTrue($reflection->isFinal(), sprintf('%s must be final.', $class));
            self::assertTrue(
                $reflection->isSubclassOf(DomainException::class),
                sprintf('%s must extend %s.', $class, DomainException::class),
            );
        }
    }

    public function testGetCodeReturnsIntZero(): void
    {
        $exception = new CurrencyMismatchException('boom');

        self::assertSame(0, $exception->getCode());
        self::assertNotSame($exception->errorCode(), $exception->getCode());
    }
}
