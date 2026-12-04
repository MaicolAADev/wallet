<?php

declare(strict_types=1);

/**
 * Aplica las migraciones pendientes de database/migrations.
 * Uso: php bin/migrate.php
 */

use App\Config\Config;
use App\Config\Environment;
use App\Database\Database;
use App\Database\Migrator;

require __DIR__ . '/../src/autoload.php';

$rootDir = dirname(__DIR__);
$config = Config::fromEnvironment(Environment::load($rootDir . '/.env'));
$migrator = new Migrator(new Database($config->database), $rootDir . '/database/migrations');

$applied = $migrator->migrate();
foreach ($applied as $migration) {
    echo "Aplicada: {$migration}" . PHP_EOL;
}
echo $applied === [] ? 'No hay migraciones pendientes.' . PHP_EOL : 'Base de datos al día.' . PHP_EOL;
