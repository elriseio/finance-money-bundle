<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\Runner;

/**
 * Process-local memory and opcache probe for the integration
 * load-testing scenarios.
 *
 * The probe reads `/proc/self/status` directly on Linux to capture
 * `VmHWM` (peak resident set size) and `VmRSS` (current resident
 * set size) without depending on a Symfony component, a PECL
 * extension, or an external library. The dependency surface stays
 * minimal — this is the only `itests/` class with any
 * platform-conditional code.
 *
 * On non-Linux platforms the probe returns `0` for both RSS
 * readers and an empty array for the opcache reader. The metrics
 * collector (DE-012) records `note: peak_rss unavailable` /
 * `note: opcache disabled` accordingly so the JSON envelope stays
 * self-describing across operator-local and CI runs.
 */
final class ProcessMemoryProbe
{
    private const PROC_STATUS_PATH = '/proc/self/status';

    public function peakRssBytes(): int
    {
        return $this->readProcField('VmHWM:');
    }

    public function currentRssBytes(): int
    {
        return $this->readProcField('VmRSS:');
    }

    /**
     * @return array<string, mixed>
     */
    public function opcacheStatus(): array
    {
        if (!function_exists('opcache_get_status')) {
            return [];
        }

        $status = opcache_get_status(false);

        return is_array($status) ? $status : [];
    }

    private function readProcField(string $field): int
    {
        if (!is_readable(self::PROC_STATUS_PATH)) {
            return 0;
        }

        $contents = file_get_contents(self::PROC_STATUS_PATH);
        if ($contents === false) {
            return 0;
        }

        $needle = $field;
        foreach (preg_split('/\R/u', $contents) ?: [] as $line) {
            if (str_starts_with($line, $needle)) {
                $tokens = preg_split('/\s+/', trim($line));
                if ($tokens !== false && isset($tokens[1]) && is_numeric($tokens[1])) {
                    return ((int) $tokens[1]) * 1024;
                }
            }
        }

        return 0;
    }
}
