<?php

declare(strict_types=1);

/**
 * RoadRunner worker configuration stub for the parallel runner's
 * Roadrunner worker-model (DE-013). The config defines one server
 * with one in-memory worker pool and a 256 MB memory cap; the only
 * route is the request handler in `rr_handler.php`, which exec's
 * the same `cli-loop` command line as the parallel runner.
 *
 * This file is intentionally minimal: the bundle's load-testing
 * surface does not exercise RoadRunner's full feature set, only
 * the long-running-worker shape. Future HTTP probes land against
 * the same handler without rewriting this config.
 */

return [
    'server' => [
        'command' => 'php ' . __DIR__ . '/../runner/rr_handler.php',
        'user' => 'www-data',
        'group' => 'www-data',
        'reload' => true,
        'supervisor' => [
            'max_worker_memory_usage' => 256, // MB
            'max_worker_count' => 1,
        ],
    ],
    'pools' => [
        'in_memory' => [
            'num_workers' => 1,
        ],
    ],
];
