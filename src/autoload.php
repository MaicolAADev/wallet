<?php

declare(strict_types=1);

/**
 * Autoload PSR-4 sin Composer: App\Foo\Bar => src/Foo/Bar.php
 */
spl_autoload_register(static function (string $class): void {
    $namespaces = [
        'App\\'   => __DIR__ . '/',
        'Tests\\' => __DIR__ . '/../tests/',
    ];

    foreach ($namespaces as $prefix => $baseDir) {
        if (!str_starts_with($class, $prefix)) {
            continue;
        }

        $file = $baseDir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
        return;
    }
});
