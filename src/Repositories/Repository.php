<?php

declare(strict_types=1);

/**
 * Base de los repositorios. Todos comparten la misma conexión, así que una
 * transacción abierta desde uno incluye las consultas de los demás.
 */
abstract class Repository
{
    /**
     * @param PDO $db
     */
    public function __construct(protected PDO $db)
    {
    }

    /**
     * Ejecuta $callback dentro de una transacción de BD: commit si termina
     * bien, rollback si lanza una excepción.
     *
     * @param callable $callback
     * @return mixed Lo que devuelva $callback.
     * @throws Throwable La excepción de $callback, después del rollback.
     */
    public function transaction(callable $callback): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $callback();
            $this->db->commit();
            return $result;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
