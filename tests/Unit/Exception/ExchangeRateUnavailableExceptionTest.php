<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Exception;

use Elrise\Finance\Bundle\Money\Exception\DomainException;
use Elrise\Finance\Bundle\Money\Exception\ExchangeRateUnavailableException;
use PHPUnit\Framework\TestCase;

final class ExchangeRateUnavailableExceptionTest extends TestCase
{
    public function testCarriesStructuredContext(): void
    {
        $exception = new ExchangeRateUnavailableException(
            'No exchange rate from USD to EUR at 2026-01-01.',
            [
                'from' => 'USD',
                'to' => 'EUR',
                'as_of' => '2026-01-01T00:00:00+00:00',
                'source' => 'AcmeProvider',
            ],
        );

        self::assertSame(
            [
                'from' => 'USD',
                'to' => 'EUR',
                'as_of' => '2026-01-01T00:00:00+00:00',
                'source' => 'AcmeProvider',
            ],
            $exception->context(),
        );
        self::assertSame('MISSING', $exception->errorCode());
    }

    public function testDefaultsToMissingCode(): void
    {
        $exception = new ExchangeRateUnavailableException('No rate.');

        self::assertSame('MISSING', $exception->errorCode());
        self::assertSame([], $exception->context());
    }

    public function testHonoursUnsupportedPairCode(): void
    {
        $exception = new ExchangeRateUnavailableException(
            'Provider rejects the pair.',
            ['from' => 'USD', 'to' => 'EUR'],
            ExchangeRateUnavailableException::CODE_UNSUPPORTED_PAIR,
        );

        self::assertSame('UNSUPPORTED_PAIR', $exception->errorCode());
    }

    public function testHonoursStaleCode(): void
    {
        $exception = new ExchangeRateUnavailableException(
            'Rate too old.',
            ['from' => 'USD', 'to' => 'EUR', 'age_seconds' => 86400],
            ExchangeRateUnavailableException::CODE_STALE,
        );

        self::assertSame('STALE', $exception->errorCode());
        self::assertSame(['from' => 'USD', 'to' => 'EUR', 'age_seconds' => 86400], $exception->context());
    }

    public function testExtendsDomainException(): void
    {
        self::assertInstanceOf(
            DomainException::class,
            new ExchangeRateUnavailableException('boom'),
        );
    }

    public function testWithContextMergesAndPreservesCode(): void
    {
        $base = new ExchangeRateUnavailableException(
            'Stale rate.',
            ['from' => 'USD', 'to' => 'EUR'],
            ExchangeRateUnavailableException::CODE_STALE,
        );
        $enriched = $base->withContext(['age_seconds' => 3600, 'as_of' => '2026-01-01T00:00:00+00:00']);

        self::assertNotSame($base, $enriched);
        self::assertSame(
            ['from' => 'USD', 'to' => 'EUR', 'age_seconds' => 3600, 'as_of' => '2026-01-01T00:00:00+00:00'],
            $enriched->context(),
        );
        self::assertSame('STALE', $enriched->errorCode());
    }

    public function testToArrayReturnsJsonFriendlyShape(): void
    {
        $exception = new ExchangeRateUnavailableException(
            'No exchange rate.',
            ['from' => 'USD', 'to' => 'EUR'],
        );

        self::assertSame(
            [
                'class' => ExchangeRateUnavailableException::class,
                'message' => 'No exchange rate.',
                'context' => ['from' => 'USD', 'to' => 'EUR'],
            ],
            $exception->toArray(),
        );
    }
}
