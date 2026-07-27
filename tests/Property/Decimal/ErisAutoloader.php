<?php

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'Eris\\', 5) !== 0) {
        return;
    }

    $path = '/tmp/eris/src/' . str_replace('\\', '/', substr($class, 5)) . '.php';
    if (is_file($path)) {
        require_once $path;
    }
}, prepend: true);
