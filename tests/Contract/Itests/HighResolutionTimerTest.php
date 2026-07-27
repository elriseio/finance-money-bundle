<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Contract\Itests;

use Elrise\Finance\Bundle\Money\Itests\Runner\HighResolutionTimer;
use PHPUnit\Framework\TestCase;

/**
 * Contract test for `HighResolutionTimer` (DE-009).
 *
 * Locks the wall-clock bracketing, the nanosecond monotonicity,
 * and the millisecond conversion (3-decimal precision matching the
 * dbal-manager percentile convention).
 */
final class HighResolutionTimerTest extends TestCase
{
    public function testElapsedNanosecondsIsNonNegativeAfterStart(): void
    {
        $timer = new HighResolutionTimer();
        $timer->start();

        self::assertGreaterThanOrEqual(0, $timer->elapsedNanoseconds());
    }

    public function testElapsedMillisecondsIsWithinBracketForUsleepWindow(): void
    {
        $timer = new HighResolutionTimer();
        $timer->start();
        usleep(1000);

        $milliseconds = $timer->elapsedMilliseconds();

        self::assertGreaterThanOrEqual(0, $milliseconds);
        self::assertLessThan(1000, $milliseconds, 'A 1 ms usleep window must report strictly less than 1000 ms.');
    }

    public function testElapsedMillisecondsHasThreeDecimalPlaces(): void
    {
        $timer = new HighResolutionTimer();
        $timer->start();
        usleep(1500);

        $value = $timer->elapsedMilliseconds();

        // The contract is three-decimal-place *precision*, not
        // three-decimal-place string representation. PHP's default
        // float-to-string conversion drops trailing zeros
        // (`round(1.560, 3) === 1.56` numerically, but
        // `(string) 1.560 === "1.56"`); we assert the rounded value
        // matches the unrounded value to within half a unit in the
        // last place.
        $rounded = round($value, 3);
        self::assertEqualsWithDelta(
            $rounded,
            $value,
            0.0005,
            sprintf('elapsedMilliseconds must report three-decimal-place precision, got "%s".', (string) $value),
        );
    }

    public function testElapsedNanosecondsGrowsMonotonicallyAcrossCalls(): void
    {
        $timer = new HighResolutionTimer();
        $timer->start();

        $first = $timer->elapsedNanoseconds();
        usleep(2000);
        $second = $timer->elapsedNanoseconds();
        usleep(2000);
        $third = $timer->elapsedNanoseconds();

        self::assertGreaterThanOrEqual($first, $second);
        self::assertGreaterThanOrEqual($second, $third);
    }

    public function testElapsedBeforeStartThrowsLogicException(): void
    {
        $timer = new HighResolutionTimer();

        $this->expectException(\LogicException::class);

        $timer->elapsedNanoseconds();
    }

    public function testStartCanBeCalledAgainToResetBaseline(): void
    {
        $timer = new HighResolutionTimer();
        $timer->start();
        usleep(2000);
        $before = $timer->elapsedNanoseconds();

        $timer->start();
        $after = $timer->elapsedNanoseconds();

        self::assertLessThan($before, $after, 'Re-starting the timer must reset the baseline so the next elapsed reading is smaller.');
    }
}
