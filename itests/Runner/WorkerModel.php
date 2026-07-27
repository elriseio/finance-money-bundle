<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Itests\Runner;

/**
 * Worker-model matrix for the parallel runner (DE-013).
 *
 * Each case models one of the three deployment shapes the bundle
 * load-tests against:
 *
 *   - `Fpm` — PHP-FPM, the deployment target for HTTP-fronted
 *     apps. The current implementation reuses the `cli-loop`
 *     command line inside an `php -S` server (the FPM HTTP probe
 *     is a future enhancement; the case shape is locked in so the
 *     matrix does not have to be re-shaped when the HTTP probe
 *     lands).
 *   - `CliLoop` — single long-running PHP process loop, the
 *     conservative baseline. The runner runs the scenario
 *     directly via `php -d memory_limit=512M` with no extra
 *     prefix.
 *   - `Roadrunner` — RoadRunner long-running worker, the reference
 *     for production PHP-runtime processes. The runner uses
 *     `rr worker -c itests/fixtures/rr-config.php`; when the
 *     `rr` binary is not present on `PATH` the runner records a
 *     `note: roadrunner binary not present; falling back to
 *     cli-loop` and uses the `cli-loop` command line. The
 *     smoke gate must pass regardless of whether `rr` is
 *     installed.
 *
 * The enum exposes the per-model command prefix via
 * {@see self::bootCommand()} and a runtime availability check via
 * {@see self::isAvailable()}.
 */
enum WorkerModel: string
{
    case Fpm = 'fpm';
    case CliLoop = 'cli-loop';
    case Roadrunner = 'roadrunner';

    /**
     * @return list<string>
     */
    public function bootCommand(): array
    {
        return match ($this) {
            self::Fpm => ['php', '-S', '127.0.0.1:0', 'itests/fixtures/fpm_router.php'],
            self::CliLoop => ['php', '-d', 'memory_limit=512M'],
            self::Roadrunner => ['rr', 'worker', '-c', 'itests/fixtures/rr-config.php'],
        };
    }

    public function isAvailable(): bool
    {
        return match ($this) {
            self::Fpm, self::CliLoop => true,
            self::Roadrunner => self::commandExists('rr'),
        };
    }

    private static function commandExists(string $command): bool
    {
        $path = getenv('PATH');
        if (!is_string($path) || $path === '') {
            return false;
        }

        foreach (explode(PATH_SEPARATOR, $path) as $dir) {
            $candidate = rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $command;
            if (is_file($candidate) && is_executable($candidate)) {
                return true;
            }
        }

        return false;
    }
}
