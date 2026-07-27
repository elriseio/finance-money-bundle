<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

if (getenv('ERIS_SEED') === false) {
    putenv('ERIS_SEED=20260727');
}
