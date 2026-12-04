<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Enums\Currency;
use App\Enums\TransactionStatus;
use App\Models\Money;
use App\Models\Transaction;
use App\Models\TransactionSummary;
use DateTimeImmutable;
use RuntimeException;

final class TransactionRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Crea el depósito en estado pendiente o, si ya existe uno con la misma
     * llave de idempotencia (doble clic, reenvío del formulario), devuelve
     * ese. Si dos peticiones llegan a la vez, el índice único hace que la
     * segunda espere a la primera y encuentre su fila.
     */
    public function createOrFind(int $userId, Money $amount, string $idempotencyKey): Transaction
    {
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO transactions (user_id, amount, currency, idempotency_key)
             VALUES (:user_id, :amount, :currency, :idempotency_key)
             ON CONFLICT (idempotency_key) DO NOTHING
             RETURNING *'
        );
        $stmt->execute([
            'user_id' => $userId,
            'amount' => $amount->amount,
            'currency' => $amount->currency->value,
            'idempotency_key' => $idempotencyKey,
        ]);

        $row = $stmt->fetch();
        if ($row !== false) {
            return $this->hydrate($row);
        }

        return $this->fetchOne('SELECT * FROM transactions WHERE idempotency_key = :key', ['key' => $idempotencyKey])
            ?? throw new RuntimeException("No se encontró el depósito con llave {$idempotencyKey}.");
    }

    public function find(int $id): ?Transaction
    {
        return $this->fetchOne('SELECT * FROM transactions WHERE id = :id', ['id' => $id]);
    }

    /** Bloquea la fila hasta que termine la transacción de BD actual. */
    public function findForUpdate(int $id): ?Transaction
    {
        return $this->fetchOne('SELECT * FROM transactions WHERE id = :id FOR UPDATE', ['id' => $id]);
    }

    public function findByPaymentIntentForUpdate(string $paymentIntentId): ?Transaction
    {
        return $this->fetchOne(
            'SELECT * FROM transactions WHERE stripe_payment_intent_id = :pi FOR UPDATE',
            ['pi' => $paymentIntentId]
        );
    }

    /** Busca por ID de sesión (cs_...) o de PaymentIntent (pi_...). */
    public function findByStripeId(string $stripeId): ?Transaction
    {
        return $this->fetchOne(
            'SELECT * FROM transactions WHERE stripe_session_id = :session_id OR stripe_payment_intent_id = :pi',
            ['session_id' => $stripeId, 'pi' => $stripeId]
        );
    }

    /** @return list<TransactionSummary> */
    public function latest(int $limit): array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT t.*, u.name AS user_name
               FROM transactions t
               JOIN users u ON u.id = t.user_id
              ORDER BY t.id DESC
              LIMIT :limit'
        );
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return array_map(
            fn (array $row): TransactionSummary => new TransactionSummary($this->hydrate($row), (string) $row['user_name']),
            $stmt->fetchAll()
        );
    }

    /** Guarda la sesión de Checkout. Nunca reemplaza una sesión distinta ya guardada. */
    public function attachCheckoutSession(int $id, string $sessionId): void
    {
        $stmt = $this->db->pdo()->prepare(
            'UPDATE transactions SET stripe_session_id = :session_id
              WHERE id = :id AND (stripe_session_id IS NULL OR stripe_session_id = :current_session_id)'
        );
        $stmt->execute(['session_id' => $sessionId, 'id' => $id, 'current_session_id' => $sessionId]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException("La transacción #{$id} ya tiene otra sesión de Checkout.");
        }
    }

    /** Marca como fallido un depósito que no llegó a tener sesión de pago. */
    public function markFailed(int $id, string $reason): void
    {
        $stmt = $this->db->pdo()->prepare(
            "UPDATE transactions SET status = :status, failure_message = :reason
              WHERE id = :id AND status = :pending"
        );
        $stmt->execute([
            'status' => TransactionStatus::FAILED->value,
            'reason' => $reason,
            'id' => $id,
            'pending' => TransactionStatus::PENDING->value,
        ]);
    }

    /** Actualiza estado y mensaje de error. Si $paymentIntentId es null se conserva el guardado. */
    public function updateStatus(int $id, TransactionStatus $status, ?string $paymentIntentId, ?string $failureMessage): void
    {
        $stmt = $this->db->pdo()->prepare(
            'UPDATE transactions
                SET status = :status,
                    stripe_payment_intent_id = COALESCE(:pi, stripe_payment_intent_id),
                    failure_message = :failure_message
              WHERE id = :id'
        );
        $stmt->execute([
            'status' => $status->value,
            'pi' => $paymentIntentId,
            'failure_message' => $failureMessage,
            'id' => $id,
        ]);
    }

    public function markCredited(int $id): void
    {
        $this->db->pdo()
            ->prepare('UPDATE transactions SET credited_at = now() WHERE id = :id AND credited_at IS NULL')
            ->execute(['id' => $id]);
    }

    public function updateRefund(int $id, Money $refundedAmount, TransactionStatus $status): void
    {
        $this->db->pdo()
            ->prepare('UPDATE transactions SET refunded_amount = :refunded, status = :status WHERE id = :id')
            ->execute(['refunded' => $refundedAmount->amount, 'status' => $status->value, 'id' => $id]);
    }

    /** @param array<string, scalar> $params */
    private function fetchOne(string $sql, array $params): ?Transaction
    {
        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $this->hydrate($row);
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): Transaction
    {
        $currency = Currency::from((string) $row['currency']);

        return new Transaction(
            id: (int) $row['id'],
            userId: (int) $row['user_id'],
            amount: Money::ofMinor((int) $row['amount'], $currency),
            status: TransactionStatus::from((string) $row['status']),
            idempotencyKey: (string) $row['idempotency_key'],
            stripeSessionId: $row['stripe_session_id'] ?? null,
            stripePaymentIntentId: $row['stripe_payment_intent_id'] ?? null,
            failureMessage: $row['failure_message'] ?? null,
            refundedAmount: Money::ofMinor((int) $row['refunded_amount'], $currency),
            creditedAt: $row['credited_at'] === null ? null : new DateTimeImmutable((string) $row['credited_at']),
            createdAt: new DateTimeImmutable((string) $row['created_at']),
            updatedAt: new DateTimeImmutable((string) $row['updated_at']),
        );
    }
}
