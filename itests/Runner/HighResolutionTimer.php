<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\Runner;

/**
 * Monotonic high-resolution timer for the integration load-testing
 * scenarios.
 *
 * The class wraps `hrtime(true)` so every scenario run measures
 * elapsed wall time without depending on system calls (`gettimeofday`,
 * `clock_gettime`) that vary across operating systems. The result
 * is always monotonic — `hrtime(true)` is unaffected by wall-clock
 * adjustments made by NTP, DST, or manual `date` overrides —
 * which keeps the per-run duration reproducible across CI and
 * operator-local runs.
 *
 * The class is a plain value object: no I/O, no dependency on
 * globals. Scenarios instantiate it once at the start of the run
 * and call {@see start()} immediately before the timed loop
 * begins.
 */
final class HighResolutionTimer
{
    private int $startedAtNanoseconds = 0;

    public function start(): void
    {
        $this->startedAtNanoseconds = hrtime(true);
    }

    public function elapsedNanoseconds(): int
    {
        if ($this->startedAtNanoseconds === 0) {
            throw new \LogicException('HighResolutionTimer::start() must be called before elapsedNanoseconds().');
        }

        return hrtime(true) - $this->startedAtNanoseconds;
    }

    /**
     * Return the elapsed duration expressed in milliseconds with
     * three decimal places (matches the dbal-manager percentile
     * convention used in the metrics collector).
     */
    public function elapsedMilliseconds(): float
    {
        return round($this->elapsedNanoseconds() / 1e6, 3);
    }
}
