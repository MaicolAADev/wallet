<?php

declare(strict_types=1);

/**
 * Consultas de la tabla webhook_events: eventos recibidos de Stripe.
 */
class WebhookEventRepository extends Repository
{
    /**
     * Guarda el evento si no existía.
     *
     * @param string $eventId evt_...
     * @param string $type    Tipo del evento, por ejemplo checkout.session.completed.
     * @param string $payload Cuerpo crudo del webhook.
     * @return void
     */
    public function save(string $eventId, string $type, string $payload): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO webhook_events (id, type, payload) VALUES (:id, :type, :payload)
             ON CONFLICT (id) DO NOTHING'
        );
        $stmt->execute(['id' => $eventId, 'type' => $type, 'payload' => $payload]);
    }

    /**
     * Si el evento ya se procesó.
     *
     * @param string $eventId
     * @return bool
     */
    public function isProcessed(string $eventId): bool
    {
        $stmt = $this->db->prepare('SELECT processed_at FROM webhook_events WHERE id = :id');
        $stmt->execute(['id' => $eventId]);
        $processedAt = $stmt->fetchColumn();
        return $processedAt !== false && $processedAt !== null;
    }

    /**
     * Marca el evento como procesado y limpia el error anterior.
     *
     * @param string $eventId
     * @return void
     */
    public function markProcessed(string $eventId): void
    {
        $stmt = $this->db->prepare('UPDATE webhook_events SET processed_at = now(), error = NULL WHERE id = :id');
        $stmt->execute(['id' => $eventId]);
    }

    /**
     * Guarda el error con el que falló el procesamiento.
     *
     * @param string $eventId
     * @param string $error
     * @return void
     */
    public function markFailed(string $eventId, string $error): void
    {
        $stmt = $this->db->prepare('UPDATE webhook_events SET error = :error WHERE id = :id');
        $stmt->execute(['error' => $error, 'id' => $eventId]);
    }
}
