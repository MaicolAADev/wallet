<?php

declare(strict_types=1);

/**
 * Consultas de la tabla transactions.
 */
class TransactionRepository extends Repository
{
    /**
     * Últimas transacciones con el nombre del usuario.
     *
     * @param int $limit
     * @return Transaction[]
     */
    public function latest(int $limit): array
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
        return array_map([Transaction::class, 'fromRow'], $stmt->fetchAll());
    }

    /**
     * Busca una transacción por ID.
     *
     * @param int $id
     * @return Transaction|null
     */
    public function find(int $id): ?Transaction
    {
        return $this->fetchOne('SELECT * FROM transactions WHERE id = :id', ['id' => $id]);
    }

    /**
     * Busca una transacción y bloquea la fila hasta que termine la transacción
     *
     * @param int $id
     * @return Transaction|null
     */
    public function findForUpdate(int $id): ?Transaction
    {
        return $this->fetchOne('SELECT * FROM transactions WHERE id = :id FOR UPDATE', ['id' => $id]);
    }

    /**
     * Busca una transacción por el ID de su sesión o de su PaymentIntent.
     *
     * @param string $stripeId cs_... o pi_...
     * @return Transaction|null
     */
    public function findByStripeId(string $stripeId): ?Transaction
    {
        return $this->fetchOne(
            'SELECT * FROM transactions WHERE stripe_session_id = :sid OR stripe_payment_intent_id = :pid',
            ['sid' => $stripeId, 'pid' => $stripeId]
        );
    }

    /**
     * Registra un depósito en estado pending.
     *
     * @param int    $userId
     * @param int    $amount   Monto en centavos.
     * @param string $currency
     * @return Transaction Transacción creada.
     */
    public function create(int $userId, int $amount, string $currency): Transaction
    {
        $stmt = $this->db->prepare(
            'INSERT INTO transactions (user_id, amount, currency)
             VALUES (:user_id, :amount, :currency)
             RETURNING *'
        );
        $stmt->execute(['user_id' => $userId, 'amount' => $amount, 'currency' => $currency]);
        return Transaction::fromRow($stmt->fetch());
    }

    /**
     * Guarda el ID de la sesión de Checkout creada para la transacción.
     *
     * @param int    $id
     * @param string $sessionId cs_...
     * @return void
     */
    public function attachCheckoutSession(int $id, string $sessionId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE transactions SET stripe_session_id = :sid, updated_at = now() WHERE id = :id'
        );
        $stmt->execute(['sid' => $sessionId, 'id' => $id]);
    }

    /**
     * Marca la transacción como fallida, salvo que ya sea exitosa.
     *
     * @param int    $id
     * @param string $reason Motivo del fallo.
     * @return void
     */
    public function markFailed(int $id, string $reason): void
    {
        $stmt = $this->db->prepare(
            'UPDATE transactions SET status = :failed, failure_message = :reason, updated_at = now()
              WHERE id = :id AND status <> :succeeded'
        );
        $stmt->execute([
            'failed'    => Transaction::FAILED,
            'succeeded' => Transaction::SUCCEEDED,
            'reason'    => $reason,
            'id'        => $id,
        ]);
    }

    /**
     * Actualiza estado, PaymentIntent y mensaje de error.
     *
     * @param int         $id
     * @param string      $status
     * @param string|null $paymentIntentId Si es null se conserva el que ya tenía.
     * @param string|null $failureMessage
     * @return void
     */
    public function updateStatus(int $id, string $status, ?string $paymentIntentId, ?string $failureMessage): void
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
            'id'      => $id,
        ]);
    }

    /**
     * Guarda la fecha en que el monto se sumó a la billetera.
     *
     * @param int $id
     * @return void
     */
    public function markCredited(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE transactions SET credited_at = now() WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /**
     * Ejecuta una consulta y devuelve la primera fila como modelo.
     *
     * @param string               $sql
     * @param array<string, mixed> $params
     * @return Transaction|null
     */
    private function fetchOne(string $sql, array $params): ?Transaction
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ? Transaction::fromRow($row) : null;
    }
}
