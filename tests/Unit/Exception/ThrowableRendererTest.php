<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Exception;

use Elrise\Finance\Bundle\Money\Exception\CurrencyMismatchException;
use Elrise\Finance\Bundle\Money\Exception\DivisionByZeroException;
use Elrise\Finance\Bundle\Money\Exception\InvalidAmountException;
use Elrise\Finance\Bundle\Money\Exception\ThrowableRenderer;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ThrowableRendererTest extends TestCase
{
    public function testRendersDomainExceptionWithContext(): void
    {
        $exception = new CurrencyMismatchException(
            'Currency mismatch: USD vs EUR.',
            ['code_from' => 'USD', 'code_to' => 'EUR'],
        );

        $payload = ThrowableRenderer::toLoggableArray($exception);

        self::assertSame(CurrencyMismatchException::class, $payload['class']);
        self::assertSame('Currency mismatch: USD vs EUR.', $payload['message']);
        self::assertSame(['code_from' => 'USD', 'code_to' => 'EUR'], $payload['context']);
        self::assertIsString($payload['file']);
        self::assertStringEndsWith('.php', $payload['file']);
        self::assertStringNotContainsString('/', $payload['file'], 'file must be basename only, no absolute path.');
        self::assertIsInt($payload['line']);
        self::assertGreaterThan(0, $payload['line']);
    }

    public function testEmptyContextForNonDomainException(): void
    {
        $exception = new DivisionByZeroException('boom');

        $payload = ThrowableRenderer::toLoggableArray($exception);

        self::assertSame(DivisionByZeroException::class, $payload['class']);
        self::assertSame('boom', $payload['message']);
        self::assertSame([], $payload['context']);
    }

    public function testRendersNonDomainThrowable(): void
    {
        $exception = new RuntimeException('upstream');

        $payload = ThrowableRenderer::toLoggableArray($exception);

        self::assertSame(RuntimeException::class, $payload['class']);
        self::assertSame('upstream', $payload['message']);
        self::assertSame([], $payload['context']);
    }

    public function testFileBasenameNeverContainsAbsolutePath(): void
    {
        $exception = new CurrencyMismatchException('boom');
        $payload = ThrowableRenderer::toLoggableArray($exception);

        self::assertStringNotContainsString('/home/', $payload['file']);
        self::assertStringNotContainsString('\\Users\\', $payload['file']);
        self::assertStringNotContainsString('..', $payload['file']);
        self::assertSame(basename($payload['file']), $payload['file']);
    }

    public function testRendererNeverExposesRawValueOfInvalidAmountException(): void
    {
        $rawInput = '1234567890.123456789';
        $exception = new InvalidAmountException(
            'Amount overflow.',
            [
                'input_type' => 'canonical_string',
                'value_hash' => hash('sha256', $rawInput),
            ],
            InvalidAmountException::CODE_OVERFLOW,
        );

        $payload = ThrowableRenderer::toLoggableArray($exception);

        self::assertArrayHasKey('value_hash', $payload['context']);
        self::assertArrayNotHasKey('value', $payload['context']);
        self::assertArrayNotHasKey('raw', $payload['context']);
        self::assertStringNotContainsString($rawInput, $payload['message']);
        self::assertSame(hash('sha256', $rawInput), $payload['context']['value_hash']);
    }

    public function testRendererIncludesLineNumber(): void
    {
        $exception = new CurrencyMismatchException('boom');

        $line = null;
        try {
            throw $exception;
        } catch (CurrencyMismatchException $caught) {
            $payload = ThrowableRenderer::toLoggableArray($caught);
            $line = $payload['line'];
        }

        self::assertIsInt($line);
        self::assertGreaterThan(0, $line);
    }
}
