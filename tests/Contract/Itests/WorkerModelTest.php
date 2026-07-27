<?php

declare(strict_types=1);

namespace Elrise\Finance\Bundle\Money\Tests\Contract\Itests;

use Elrise\Finance\Bundle\Money\Itests\Runner\WorkerModel;
use PHPUnit\Framework\TestCase;

/**
 * Contract test for the worker-model enum (DE-013).
 *
 * Locks the per-model command prefix and the runtime
 * availability probe (`isAvailable()`). The enum is the
 * single source of truth for the parallel runner's worker
 * selection; if either shape drifts the parallel runner's
 * contract drifts with it.
 */
final class WorkerModelTest extends TestCase
{
    public function testFpmBootCommand(): void
    {
        self::assertSame(
            ['php', '-S', '127.0.0.1:0', 'itests/fixtures/fpm_router.php'],
            WorkerModel::Fpm->bootCommand(),
        );
    }

    public function testCliLoopBootCommand(): void
    {
        self::assertSame(
            ['php', '-d', 'memory_limit=512M'],
            WorkerModel::CliLoop->bootCommand(),
        );
    }

    public function testRoadrunnerBootCommand(): void
    {
        self::assertSame(
            ['rr', 'worker', '-c', 'itests/fixtures/rr-config.php'],
            WorkerModel::Roadrunner->bootCommand(),
        );
    }

    public function testTryFromAcceptsCanonicalNames(): void
    {
        self::assertSame(WorkerModel::Fpm, WorkerModel::tryFrom('fpm'));
        self::assertSame(WorkerModel::CliLoop, WorkerModel::tryFrom('cli-loop'));
        self::assertSame(WorkerModel::Roadrunner, WorkerModel::tryFrom('roadrunner'));
    }

    public function testTryFromRejectsUnknownName(): void
    {
        self::assertNull(WorkerModel::tryFrom('unknown'));
        self::assertNull(WorkerModel::tryFrom('FPM')); // case-sensitive
    }

    public function testFpmAndCliLoopAreAlwaysAvailable(): void
    {
        self::assertTrue(WorkerModel::Fpm->isAvailable());
        self::assertTrue(WorkerModel::CliLoop->isAvailable());
    }

    public function testRoadrunnerAvailabilityDependsOnPath(): void
    {
        // The test asserts the documented contract: isAvailable()
        // returns false when `rr` is not on PATH, true otherwise.
        // We probe PATH directly because the implementation
        // delegates to `commandExists()`.
        $rrOnPath = false;
        $path = getenv('PATH');
        if (is_string($path) && $path !== '') {
            foreach (explode(PATH_SEPARATOR, $path) as $dir) {
                if (is_file(rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'rr')) {
                    $rrOnPath = true;
                    break;
                }
            }
        }

        self::assertSame($rrOnPath, WorkerModel::Roadrunner->isAvailable());
    }
}
