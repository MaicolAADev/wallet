<?php

declare(strict_types=1);

namespace App\Database;

use PDO;

/**
 * Aplica en orden los archivos .sql de database/migrations que todavía no
 * se han ejecutado y los registra en schema_migrations.
 */
final class Migrator
{
    private const SQL_CREATE_MIGRATIONS_TABLE =
        'CREATE TABLE IF NOT EXISTS schema_migrations (
            version     VARCHAR(255) PRIMARY KEY,
            applied_at  TIMESTAMPTZ  NOT NULL DEFAULT now()
        )';

    private const SQL_SELECT_APPLIED_VERSIONS =
        'SELECT version FROM schema_migrations';

    private const SQL_INSERT_VERSION =
        'INSERT INTO schema_migrations (version) VALUES (:version)';

    private const MIGRATION_FILE_PATTERN = '/*.sql';

    public function __construct(
        private readonly Database $db,
        private readonly string $migrationsDir,
    ) {
    }

    /** @return list<string> nombres de las migraciones aplicadas en esta ejecución */
    public function migrate(): array
    {
        $pdo = $this->db->pdo();
        $pdo->exec(self::SQL_CREATE_MIGRATIONS_TABLE);

        $applied = $pdo->query(self::SQL_SELECT_APPLIED_VERSIONS)->fetchAll(PDO::FETCH_COLUMN);
        $files = glob($this->migrationsDir . self::MIGRATION_FILE_PATTERN) ?: [];
        sort($files);

        $ran = [];
        foreach ($files as $file) {
            $version = basename($file);
            if (in_array($version, $applied, true)) {
                continue;
            }

            $this->db->transaction(function () use ($pdo, $file, $version): void {
                $pdo->exec((string) file_get_contents($file));
                $pdo->prepare(self::SQL_INSERT_VERSION)->execute(['version' => $version]);
            });
            $ran[] = $version;
        }

        return $ran;
    }
}
