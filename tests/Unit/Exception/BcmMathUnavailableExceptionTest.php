<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Exception;

use Elrise\Finance\Bundle\Money\Exception\BcmMathUnavailableException;
use Elrise\Finance\Bundle\Money\Exception\DomainException;
use PHPUnit\Framework\TestCase;

final class BcmMathUnavailableExceptionTest extends TestCase
{
    public function testEmptyContextIsTheCanonicalShape(): void
    {
        $exception = new BcmMathUnavailableException('ext-bcmath is required.');

        self::assertSame([], $exception->context());
        self::assertSame('EXT_MISSING', $exception->errorCode());
        self::assertSame('ext-bcmath is required.', $exception->getMessage());
    }

    public function testExtendsDomainException(): void
    {
        self::assertInstanceOf(DomainException::class, new BcmMathUnavailableException('boom'));
    }

    public function testWithContextAcceptsDiagnostic(): void
    {
        $exception = (new BcmMathUnavailableException('ext-bcmath is required.'))
            ->withContext(['php_version' => '8.3.0', 'extension_loaded' => false]);

        self::assertSame(
            ['php_version' => '8.3.0', 'extension_loaded' => false],
            $exception->context(),
        );
        self::assertSame('EXT_MISSING', $exception->errorCode());
    }

    public function testToArrayReturnsJsonFriendlyShape(): void
    {
        $exception = new BcmMathUnavailableException('ext-bcmath is required.');

        self::assertSame(
            [
                'class' => BcmMathUnavailableException::class,
                'message' => 'ext-bcmath is required.',
                'context' => [],
            ],
            $exception->toArray(),
        );
    }
}
