<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Unit\Exception;

use Elrise\Finance\Bundle\Money\Exception\DomainException;
use Elrise\Finance\Bundle\Money\Exception\MathScaleException;
use PHPUnit\Framework\TestCase;

final class MathScaleExceptionTest extends TestCase
{
    public function testCarriesScaleFromAndScaleTo(): void
    {
        $exception = new MathScaleException(
            'Incompatible scales.',
            ['scale_from' => 4, 'scale_to' => 2],
            MathScaleException::CODE_INCOMPATIBLE_SCALE,
        );

        self::assertSame(['scale_from' => 4, 'scale_to' => 2], $exception->context());
        self::assertSame('INCOMPATIBLE_SCALE', $exception->errorCode());
    }

    public function testDefaultsToIncompatibleScaleCode(): void
    {
        $exception = new MathScaleException('Incompatible.', ['scale_from' => 4, 'scale_to' => 2]);

        self::assertSame('INCOMPATIBLE_SCALE', $exception->errorCode());
    }

    public function testHonoursNegativeScaleCode(): void
    {
        $exception = new MathScaleException(
            'Scale must be >= 0.',
            ['scale_from' => -1, 'scale_to' => 0],
            MathScaleException::CODE_NEGATIVE_SCALE,
        );

        self::assertSame('NEGATIVE_SCALE', $exception->errorCode());
        self::assertSame(['scale_from' => -1, 'scale_to' => 0], $exception->context());
    }

    public function testExtendsDomainException(): void
    {
        self::assertInstanceOf(DomainException::class, new MathScaleException('boom'));
    }

    public function testWithContextMergesAndPreservesCode(): void
    {
        $base = new MathScaleException(
            'Incompatible.',
            ['scale_from' => 4],
            MathScaleException::CODE_INCOMPATIBLE_SCALE,
        );
        $enriched = $base->withContext(['scale_to' => 2, 'reason' => 'rounding_required']);

        self::assertNotSame($base, $enriched);
        self::assertSame(
            ['scale_from' => 4, 'scale_to' => 2, 'reason' => 'rounding_required'],
            $enriched->context(),
        );
        self::assertSame('INCOMPATIBLE_SCALE', $enriched->errorCode());
    }

    public function testToArrayReturnsJsonFriendlyShape(): void
    {
        $exception = new MathScaleException(
            'Incompatible scales.',
            ['scale_from' => 4, 'scale_to' => 2],
        );

        self::assertSame(
            [
                'class' => MathScaleException::class,
                'message' => 'Incompatible scales.',
                'context' => ['scale_from' => 4, 'scale_to' => 2],
            ],
            $exception->toArray(),
        );
    }
}
