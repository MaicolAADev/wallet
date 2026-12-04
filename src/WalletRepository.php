<?php
/**
 * Repositorio: aquí están TODAS las consultas SQL de la aplicación.
 *
 * El resto del código no escribe SQL; le pide los datos a esta clase.
 * Así, si cambia una tabla, solo hay que tocar este archivo.
 *
 * Secciones:
 *  - Usuarios y billeteras
 *  - Transacciones
 *  - Eventos de webhook
 */

declare(strict_types=1);

class WalletRepository
{
    public function __construct(private PDO $db)
    {
    }

    /**
     * Ejecuta $callback dentro de una transacción de BD: hace commit si
     * termina bien y rollback si lanza una excepción.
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

    // -----------------------------------------------------------------
    // Usuarios y billeteras
    // -----------------------------------------------------------------

    /** Usuarios con el saldo de su billetera. */
    public function users(): array
    {
        return $this->db->query(
            'SELECT u.id, u.name, u.email, w.balance, w.currency
               FROM users u
               JOIN wallets w ON w.user_id = u.id
              ORDER BY u.id'
        )->fetchAll();
    }

    public function findUser(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.id, u.name, u.email, w.balance, w.currency
               FROM users u
               JOIN wallets w ON w.user_id = u.id
              WHERE u.id = :id'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** Suma un monto (en centavos) al saldo de la billetera del usuario. */
    public function addToBalance(int $userId, int $amount): void
    {
        $stmt = $this->db->prepare('UPDATE wallets SET balance = balance + :amount WHERE user_id = :user_id');
        $stmt->execute(['amount' => $amount, 'user_id' => $userId]);
    }

    // -----------------------------------------------------------------
    // Transacciones
    // -----------------------------------------------------------------

    public function latestTransactions(int $limit = 20): array
    {
        $stmt = $this->db->prepare(
            'SELECT t.*, u.name AS user_name
               FROM transactions t
               JOIN users u ON u.id = t.user_id
              ORDER BY t.id DESC
              LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function findTransaction(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM transactions WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Igual que findTransaction(), pero bloquea la fila hasta que termine la
     * transacción de BD actual (SELECT ... FOR UPDATE). Debe usarse dentro de
     * transaction().
     */
    public function findTransactionForUpdate(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM transactions WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** Busca la transacción por el ID de Stripe (cs_... o pi_...). */
    public function findTransactionByStripeId(string $stripeId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM transactions
              WHERE stripe_session_id = :sid OR stripe_payment_intent_id = :pid'
        );
        $stmt->execute(['sid' => $stripeId, 'pid' => $stripeId]);
        return $stmt->fetch() ?: null;
    }

    /** Registra un depósito en estado pending. Devuelve el ID. */
    public function createTransaction(int $userId, int $amount, string $currency): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO transactions (user_id, amount, currency)
             VALUES (:user_id, :amount, :currency)
             RETURNING id'
        );
        $stmt->execute(['user_id' => $userId, 'amount' => $amount, 'currency' => $currency]);
        return (int) $stmt->fetchColumn();
    }

    public function attachCheckoutSession(int $transactionId, string $sessionId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE transactions SET stripe_session_id = :sid, updated_at = now() WHERE id = :id'
        );
        $stmt->execute(['sid' => $sessionId, 'id' => $transactionId]);
    }

    /** Marca como fallida una transacción (nunca una que ya fue exitosa). */
    public function markTransactionFailed(int $transactionId, string $reason): void
    {
        $stmt = $this->db->prepare(
            "UPDATE transactions SET status = 'failed', failure_message = :reason, updated_at = now()
              WHERE id = :id AND status <> 'succeeded'"
        );
        $stmt->execute(['reason' => $reason, 'id' => $transactionId]);
    }

    /**
     * Actualiza estado, mensaje de error y PaymentIntent. Si $paymentIntentId
     * es null se conserva el que ya tenía.
     */
    public function updateTransactionStatus(int $transactionId, string $status, ?string $paymentIntentId, ?string $failureMessage): void
    {
        $stmt = $this->db->prepare(
            'UPDATE transactions
                SET status = :status,
                    stripe_payment_intent_id = COALESCE(:pi, stripe_payment_intent_id),
                    failure_message = :failure,
                    updated_at = now()
              WHERE id = :id'
        );
        $stmt->execute([
            'status'  => $status,
            'pi'      => $paymentIntentId,
            'failure' => $failureMessage,
            'id'      => $transactionId,
        ]);
    }

    /** Marca la fecha en que el monto se sumó a la billetera. */
    public function markTransactionCredited(int $transactionId): void
    {
        $stmt = $this->db->prepare('UPDATE transactions SET credited_at = now() WHERE id = :id');
        $stmt->execute(['id' => $transactionId]);
    }

    // -----------------------------------------------------------------
    // Eventos de webhook
    // -----------------------------------------------------------------

    /** Guarda el evento si no existía (Stripe puede enviarlo varias veces). */
    public function saveWebhookEvent(string $eventId, string $type, string $payload): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO webhook_events (id, type, payload) VALUES (:id, :type, :payload)
             ON CONFLICT (id) DO NOTHING'
        );
        $stmt->execute(['id' => $eventId, 'type' => $type, 'payload' => $payload]);
    }

    public function isWebhookEventProcessed(string $eventId): bool
    {
        $stmt = $this->db->prepare('SELECT processed_at FROM webhook_events WHERE id = :id');
        $stmt->execute(['id' => $eventId]);
        $processedAt = $stmt->fetchColumn(); // false si no existe, null si no se ha procesado
        return $processedAt !== false && $processedAt !== null;
    }

    public function markWebhookEventProcessed(string $eventId): void
    {
        $stmt = $this->db->prepare('UPDATE webhook_events SET processed_at = now(), error = NULL WHERE id = :id');
        $stmt->execute(['id' => $eventId]);
    }

    public function markWebhookEventFailed(string $eventId, string $error): void
    {
        $stmt = $this->db->prepare('UPDATE webhook_events SET error = :error WHERE id = :id');
        $stmt->execute(['error' => $error, 'id' => $eventId]);
    }
}
