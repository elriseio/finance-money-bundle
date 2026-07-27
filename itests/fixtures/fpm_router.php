<?php

declare(strict_types=1);

/**
 * FPM router stub for the parallel runner's Fpm worker-model
 * (DE-013). The router exists so that `php -S 127.0.0.1:<port>
 * itests/fixtures/fpm_router.php` boots without a 404 — the actual
 * HTTP-side probe is a future enhancement, and the Fpm worker
 * simply exec's the same `cli-loop` command line as the parallel
 * runner.
 *
 * For now the router returns a 501 for every request; the runner
 * never makes an HTTP request against it because the Fpm
 * scenario invocation bypasses the server and calls
 * `itests/scenarios/<name>.php` directly.
 */

http_response_code(501);
header('Content-Type: application/json');
echo json_encode([
    'status' => 'not_implemented',
    'note' => 'FPM HTTP probe is a future enhancement; the Fpm worker-model runs the scenario via the cli-loop command line.',
]) . "\n";
