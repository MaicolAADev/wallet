<?php

declare(strict_types=1);

/**
 * Ejecuta las pruebas unitarias: php tests/run.php
 * Cada clase tests/Unit/*Test.php extiende TestCase; cada método público
 * que empieza por "test" es una prueba.
 */

use Tests\TestCase;

require __DIR__ . '/../src/autoload.php';

error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$passed = 0;
$failures = [];

foreach (glob(__DIR__ . '/Unit/*Test.php') ?: [] as $file) {
    $class = 'Tests\\Unit\\' . basename($file, '.php');
    $reflection = new ReflectionClass($class);
    if (!$reflection->isSubclassOf(TestCase::class) || $reflection->isAbstract()) {
        continue;
    }

    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }

        $name = $reflection->getShortName() . '::' . $method->getName();
        try {
            $method->invoke(new $class());
            $passed++;
            echo "  ✔ {$name}" . PHP_EOL;
        } catch (Throwable $e) {
            $failures[] = $name;
            echo "  ✘ {$name}" . PHP_EOL . '      ' . $e::class . ': ' . $e->getMessage() . PHP_EOL;
        }
    }
}

echo PHP_EOL . "{$passed} pruebas pasaron, " . count($failures) . ' fallaron.' . PHP_EOL;
exit($failures === [] ? 0 : 1);
