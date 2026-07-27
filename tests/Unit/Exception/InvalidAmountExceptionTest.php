<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Exception;

use Elrise\Finance\Bundle\Money\Exception\DomainException;
use Elrise\Finance\Bundle\Money\Exception\InvalidAmountException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InvalidAmountExceptionTest extends TestCase
{
    public function testCarriesStructuredContextWithHashOnly(): void
    {
        $raw = '12345.67';
        $exception = new InvalidAmountException(
            'Decimal string is malformed.',
            ['input_type' => 'canonical_string', 'value_hash' => hash('sha256', $raw)],
            InvalidAmountException::CODE_MALFORMED,
        );

        self::assertSame(
            [
                'input_type' => 'canonical_string',
                'value_hash' => hash('sha256', $raw),
            ],
            $exception->context(),
        );
        self::assertSame('MALFORMED', $exception->errorCode());
        self::assertStringNotContainsString($raw, $exception->getMessage());
    }

    public function testDefaultsToMalformedCode(): void
    {
        $exception = new InvalidAmountException(
            'malformed',
            ['input_type' => 'canonical_string', 'value_hash' => 'abc'],
        );

        self::assertSame('MALFORMED', $exception->errorCode());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function codeProvider(): iterable
    {
        yield 'MALFORMED' => [InvalidAmountException::CODE_MALFORMED];
        yield 'OVERFLOW' => [InvalidAmountException::CODE_OVERFLOW];
        yield 'EMPTY' => [InvalidAmountException::CODE_EMPTY];
        yield 'NON_NUMERIC' => [InvalidAmountException::CODE_NON_NUMERIC];
        yield 'SCALE_OVERFLOW' => [InvalidAmountException::CODE_SCALE_OVERFLOW];
    }

    #[DataProvider('codeProvider')]
    public function testHonoursEachCode(string $code): void
    {
        $exception = new InvalidAmountException(
            'msg',
            ['input_type' => 'canonical_string', 'value_hash' => 'h'],
            $code,
        );

        self::assertSame($code, $exception->errorCode());
    }

    public function testExtendsDomainException(): void
    {
        self::assertInstanceOf(DomainException::class, new InvalidAmountException('boom'));
    }

    public function testWithContextMergesAndPreservesCode(): void
    {
        $base = new InvalidAmountException(
            'overflow',
            ['input_type' => 'canonical_string', 'value_hash' => 'h'],
            InvalidAmountException::CODE_OVERFLOW,
        );
        $enriched = $base->withContext(['currency' => 'USD', 'scale_from' => 4, 'scale_to' => 2]);

        self::assertNotSame($base, $enriched);
        self::assertSame(
            [
                'input_type' => 'canonical_string',
                'value_hash' => 'h',
                'currency' => 'USD',
                'scale_from' => 4,
                'scale_to' => 2,
            ],
            $enriched->context(),
        );
        self::assertSame('OVERFLOW', $enriched->errorCode());
    }

    public function testToArrayReturnsJsonFriendlyShape(): void
    {
        $exception = new InvalidAmountException(
            'msg',
            ['input_type' => 'canonical_string', 'value_hash' => 'h'],
            InvalidAmountException::CODE_NON_NUMERIC,
        );

        self::assertSame(
            [
                'class' => InvalidAmountException::class,
                'message' => 'msg',
                'context' => ['input_type' => 'canonical_string', 'value_hash' => 'h'],
            ],
            $exception->toArray(),
        );
    }
}
