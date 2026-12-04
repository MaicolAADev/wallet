<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;

/**
 * Registro de los webhooks recibidos. Stripe puede enviar el mismo evento
 * más de una vez; la llave primaria (evt_...) evita procesarlo dos veces.
 */
final class WebhookEventRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Registra el evento si no existía y bloquea su fila hasta el final de la
     * transacción de BD. Si el mismo evento llega dos veces en paralelo, la
     * segunda petición espera aquí y luego lo encuentra ya procesado.
     * Debe llamarse dentro de Database::transaction().
     *
     * @return bool true si el evento todavía no se ha procesado
     */
    public function claim(string $eventId, string $type, string $payload): bool
    {
        $pdo = $this->db->pdo();
        $pdo->prepare(
            'INSERT INTO webhook_events (id, type, payload) VALUES (:id, :type, :payload)
             ON CONFLICT (id) DO NOTHING'
        )->execute(['id' => $eventId, 'type' => $type, 'payload' => $payload]);

        $stmt = $pdo->prepare('SELECT processed_at FROM webhook_events WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $eventId]);

        return $stmt->fetchColumn() === null;
    }

    public function markProcessed(string $eventId): void
    {
        $this->db->pdo()
            ->prepare('UPDATE webhook_events SET processed_at = now(), error = NULL WHERE id = :id')
            ->execute(['id' => $eventId]);
    }

    /**
     * Guarda el error de un evento. Se llama después del rollback, así que el
     * evento puede no existir todavía.
     *
     * @param bool $processed true si no se debe reintentar (datos inconsistentes)
     */
    public function recordFailure(string $eventId, string $type, string $payload, string $error, bool $processed): void
    {
        $this->db->pdo()->prepare(
            'INSERT INTO webhook_events (id, type, payload, error, processed_at)
             VALUES (:id, :type, :payload, :error, CASE WHEN CAST(:processed AS BOOLEAN) THEN now() END)
             ON CONFLICT (id) DO UPDATE
                SET error = EXCLUDED.error, processed_at = EXCLUDED.processed_at'
        )->execute([
            'id' => $eventId,
            'type' => $type,
            'payload' => $payload,
            'error' => $error,
            'processed' => $processed ? 'true' : 'false',
        ]);
    }
}
