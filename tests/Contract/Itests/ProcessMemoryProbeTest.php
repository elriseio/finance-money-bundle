<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Contract\Itests;

use Elrise\Finance\Bundle\Money\Itests\Runner\ProcessMemoryProbe;
use PHPUnit\Framework\TestCase;

/**
 * Contract test for `ProcessMemoryProbe` (DE-009).
 *
 * The probe has two platform-conditional paths:
 *
 *   - on Linux (`/proc/self/status` readable): `peakRssBytes()`
 *     and `currentRssBytes()` return strictly positive integers
 *     (kB scaled up to bytes);
 *   - on every other platform: both methods return `0` so the
 *     downstream metrics collector records the `peak_rss
 *     unavailable` note.
 *
 * `opcacheStatus()` returns the `opcache_get_status()` array on
 * hosts with opcache enabled, and `[]` when the extension is
 * missing or `opcache_get_status()` returns `false` (e.g. CLI
 * without opcache enabled).
 */
final class ProcessMemoryProbeTest extends TestCase
{
    public function testPeakRssBytesIsPositiveOnLinux(): void
    {
        if (!is_readable('/proc/self/status')) {
            self::markTestSkipped('Not running on a Linux host with /proc/self/status readable.');
        }

        $probe = new ProcessMemoryProbe();

        self::assertGreaterThan(0, $probe->peakRssBytes(), 'On Linux, peak RSS must be strictly positive.');
    }

    public function testCurrentRssBytesIsPositiveOnLinux(): void
    {
        if (!is_readable('/proc/self/status')) {
            self::markTestSkipped('Not running on a Linux host with /proc/self/status readable.');
        }

        $probe = new ProcessMemoryProbe();

        self::assertGreaterThan(0, $probe->currentRssBytes(), 'On Linux, current RSS must be strictly positive.');
    }

    public function testCurrentRssBytesDoesNotExceedPeakRssBytes(): void
    {
        if (!is_readable('/proc/self/status')) {
            self::markTestSkipped('Not running on a Linux host with /proc/self/status readable.');
        }

        $probe = new ProcessMemoryProbe();

        self::assertGreaterThanOrEqual(
            $probe->currentRssBytes(),
            $probe->peakRssBytes(),
            'Current RSS is a snapshot; peak RSS is monotonic and cannot be smaller.',
        );
    }

    public function testOpcacheStatusReturnsArray(): void
    {
        $probe = new ProcessMemoryProbe();
        $status = $probe->opcacheStatus();

        // The contract: the probe always returns an array. On a host
        // with opcache enabled, it contains the live opcache_get_status()
        // payload; on a host without it, the array is empty.
        if (function_exists('opcache_get_status') && opcache_get_status(false) !== false) {
            self::assertNotSame([], $status, 'With opcache enabled the status array must be non-empty.');
        } else {
            self::assertSame([], $status, 'Without opcache enabled the probe must report an empty array.');
        }
    }
}
