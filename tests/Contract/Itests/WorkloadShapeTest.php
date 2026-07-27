<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Contract\Itests;

use Elrise\Finance\Bundle\Money\Itests\Fixtures\WorkloadShape;
use PHPUnit\Framework\TestCase;

/**
 * Contract test for `WorkloadShape` (DE-009).
 *
 * Locks the documented values of `default()` and `smoke()` so the
 * scenarios (DE-010..DE-013) and the smoke gate (DE-014) all
 * converge on the same shape anchors. The DTO is readonly; tests
 * assert field-by-field rather than via `assertSame` on the whole
 * object so the failure message points at the offending field.
 */
final class WorkloadShapeTest extends TestCase
{
    public function testDefaultMatchesDocumentedValues(): void
    {
        $shape = WorkloadShape::default();

        self::assertSame(1000, $shape->operations, 'default operations must be 1000.');
        self::assertSame(100, $shape->chunkSize, 'default chunkSize must be 100.');
        self::assertSame(5, $shape->currencyCount, 'default currencyCount must be 5.');
        self::assertTrue($shape->warmup, 'default warmup must be true.');
    }

    public function testSmokeMatchesDocumentedValues(): void
    {
        $shape = WorkloadShape::smoke();

        self::assertSame(100, $shape->operations, 'smoke operations must be 100.');
        self::assertSame(10, $shape->chunkSize, 'smoke chunkSize must be 10.');
        self::assertSame(3, $shape->currencyCount, 'smoke currencyCount must be 3.');
        self::assertFalse($shape->warmup, 'smoke warmup must be false.');
    }

    public function testSmokeIsSmallerThanDefault(): void
    {
        $default = WorkloadShape::default();
        $smoke = WorkloadShape::smoke();

        self::assertLessThan($default->operations, $smoke->operations, 'smoke must run fewer operations than default.');
        self::assertLessThan($default->chunkSize, $smoke->chunkSize, 'smoke must use smaller chunks than default.');
        self::assertLessThan($default->currencyCount, $smoke->currencyCount, 'smoke must use fewer currencies than default.');
        self::assertNotSame($default->warmup, $smoke->warmup, 'smoke must skip the warmup phase that default enables.');
    }

    public function testConstructorExposesAllFourFields(): void
    {
        $shape = new WorkloadShape(250, 25, 4, true);

        self::assertSame(250, $shape->operations);
        self::assertSame(25, $shape->chunkSize);
        self::assertSame(4, $shape->currencyCount);
        self::assertTrue($shape->warmup);
    }
}
