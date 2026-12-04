<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\Database;
use App\Enums\TransactionStatus;
use App\Enums\WalletMovementType;
use App\Exceptions\PaymentMismatchException;
use App\Models\Money;
use App\Models\Transaction;
use App\Repositories\TransactionRepository;
use App\Repositories\WalletRepository;
use App\Services\Dto\PaymentUpdate;
use App\Stripe\Objects\Charge;
use App\Stripe\Objects\CheckoutSession;
use App\Stripe\Objects\Dispute;
use App\Stripe\Objects\PaymentIntent;
use App\Stripe\StatusMapper;
use App\Support\Logger;
use RuntimeException;

/**
 * Aplica a los depósitos lo que reporta Stripe, venga de un webhook o de
 * una consulta a la API. Es el único lugar que mueve saldo.
 *
 * Garantías:
 *  - Cada depósito se abona una sola vez (movimiento con referencia única
 *    + bloqueo de la fila con SELECT ... FOR UPDATE).
 *  - Nunca se abona si el monto, la moneda o los IDs no coinciden.
 *  - Un evento atrasado no hace retroceder el estado (ver TransactionStatus).
 */
final class PaymentSyncService
{
    public function __construct(
        private readonly Database $db,
        private readonly TransactionRepository $transactions,
        private readonly WalletRepository $wallets,
        private readonly Logger $logger,
    ) {
    }

    /**
     * @param TransactionStatus|null $status estado a aplicar; si es null se deduce de la sesión
     * @return Transaction|null null si la sesión no corresponde a ningún depósito de la app
     * @throws PaymentMismatchException
     */
    public function syncCheckoutSession(CheckoutSession $session, ?TransactionStatus $status = null): ?Transaction
    {
        $transaction = $this->findTransactionFor($session);
        if ($transaction === null) {
            return null;
        }

        return $this->apply($transaction->id, new PaymentUpdate(
            status: $status ?? StatusMapper::fromCheckoutSession($session),
            sessionId: $session->id,
            paymentIntentId: $session->paymentIntentId,
            chargedAmount: $session->totalAmount(),
            failureMessage: $session->paymentIntent?->lastPaymentError,
        ));
    }

    /** @throws PaymentMismatchException */
    public function syncPaymentIntent(PaymentIntent $intent): ?Transaction
    {
        $transaction = $this->findTransactionFor($intent);
        if ($transaction === null) {
            return null;
        }

        return $this->apply($transaction->id, new PaymentUpdate(
            status: StatusMapper::fromPaymentIntent($intent),
            sessionId: null,
            paymentIntentId: $intent->id,
            chargedAmount: $intent->receivedAmount(),
            failureMessage: $intent->lastPaymentError,
        ));
    }

    /** @throws PaymentMismatchException */
    public function syncStripeObject(CheckoutSession|PaymentIntent $object): ?Transaction
    {
        return $object instanceof CheckoutSession
            ? $this->syncCheckoutSession($object)
            : $this->syncPaymentIntent($object);
    }

    /** Busca el depósito por la metadata enviada al crear la sesión y, si no está, por el ID de Stripe. */
    public function findTransactionFor(CheckoutSession|PaymentIntent $object): ?Transaction
    {
        $byMetadata = $object->transactionId === null ? null : $this->transactions->find($object->transactionId);
        return $byMetadata ?? $this->transactions->findByStripeId($object->id);
    }

    /**
     * Descuenta de la billetera lo reembolsado en Stripe.
     *
     * @throws PaymentMismatchException
     */
    public function applyRefund(Charge $charge): ?Transaction
    {
        $paymentIntentId = $charge->paymentIntentId;
        if ($paymentIntentId === null) {
            return null;
        }

        return $this->db->transaction(function () use ($charge, $paymentIntentId): ?Transaction {
            $transaction = $this->transactions->findByPaymentIntentForUpdate($paymentIntentId);
            if ($transaction === null || !$transaction->isCredited()) {
                return $transaction;
            }

            $currency = $transaction->amount->currency;
            $refunded = $charge->refundedAmount();
            if ($refunded === null || $refunded->currency !== $currency) {
                throw new PaymentMismatchException(
                    "El reembolso del cargo {$charge->id} no está en la moneda del depósito #{$transaction->id}."
                );
            }

            // Stripe envía el total reembolsado acumulado. Se descuenta solo la
            // diferencia con lo ya registrado, así un evento repetido o atrasado
            // no descuenta dos veces.
            $totalRefunded = min($refunded->amount, $transaction->amount->amount);
            $pendingRefund = $totalRefunded - $transaction->refundedAmount->amount;
            if ($pendingRefund <= 0) {
                return $transaction;
            }

            $this->wallets->applyMovement(
                $transaction->userId,
                $transaction->id,
                WalletMovementType::REFUND,
                Money::ofMinor($pendingRefund, $currency),
                "refund:{$charge->id}:{$totalRefunded}"
            );

            $isFullRefund = $totalRefunded === $transaction->amount->amount;
            $this->transactions->updateRefund(
                $transaction->id,
                Money::ofMinor($totalRefunded, $currency),
                $isFullRefund ? TransactionStatus::REFUNDED : $transaction->status
            );

            return $this->reload($transaction->id);
        });
    }

    /**
     * Retiene el monto disputado y lo devuelve si la disputa se gana.
     *
     * @throws PaymentMismatchException
     */
    public function applyDispute(Dispute $dispute): ?Transaction
    {
        $paymentIntentId = $dispute->paymentIntentId;
        // Las consultas previas (inquiries) no retiran fondos.
        if ($paymentIntentId === null || $dispute->isInquiry()) {
            return null;
        }

        return $this->db->transaction(function () use ($dispute, $paymentIntentId): ?Transaction {
            $transaction = $this->transactions->findByPaymentIntentForUpdate($paymentIntentId);
            if ($transaction === null || !$transaction->isCredited()) {
                return $transaction;
            }

            $amount = $dispute->disputedAmount();
            if ($amount === null || $amount->currency !== $transaction->amount->currency) {
                throw new PaymentMismatchException(
                    "La disputa {$dispute->id} no está en la moneda del depósito #{$transaction->id}."
                );
            }

            // La retención se registra siempre y la devolución solo si se ganó.
            // Cada movimiento tiene referencia única, así que el saldo final es
            // el mismo sin importar el orden en que lleguen los eventos.
            $this->wallets->applyMovement(
                $transaction->userId,
                $transaction->id,
                WalletMovementType::DISPUTE_OPENED,
                $amount,
                "dispute:{$dispute->id}:opened"
            );
            if ($dispute->isWon()) {
                $this->wallets->applyMovement(
                    $transaction->userId,
                    $transaction->id,
                    WalletMovementType::DISPUTE_WON,
                    $amount,
                    "dispute:{$dispute->id}:won"
                );
            }

            return $transaction;
        });
    }

    /** @throws PaymentMismatchException */
    private function apply(int $transactionId, PaymentUpdate $update): Transaction
    {
        return $this->db->transaction(function () use ($transactionId, $update): Transaction {
            // Si llegan dos eventos del mismo pago a la vez, el segundo espera aquí al primero.
            $transaction = $this->transactions->findForUpdate($transactionId)
                ?? throw new RuntimeException("El depósito #{$transactionId} no existe.");

            if (!$transaction->matchesStripeIds($update->sessionId, $update->paymentIntentId)) {
                throw new PaymentMismatchException("Los IDs de Stripe no corresponden al depósito #{$transaction->id}.");
            }

            if (!$transaction->status->canTransitionTo($update->status)) {
                $this->logger->info(sprintf(
                    'Depósito #%d: se ignora el cambio %s → %s (evento atrasado).',
                    $transaction->id,
                    $transaction->status->value,
                    $update->status->value
                ));
                return $transaction;
            }

            if ($update->status === TransactionStatus::SUCCEEDED) {
                $this->assertChargedAmountMatches($transaction, $update->chargedAmount);
            }

            $this->transactions->updateStatus(
                $transaction->id,
                $update->status,
                $update->paymentIntentId,
                $this->failureMessageFor($transaction, $update)
            );

            if ($update->status === TransactionStatus::SUCCEEDED) {
                $credited = $this->wallets->applyMovement(
                    $transaction->userId,
                    $transaction->id,
                    WalletMovementType::DEPOSIT,
                    $transaction->amount,
                    "deposit:{$transaction->id}"
                );
                if ($credited) {
                    $this->transactions->markCredited($transaction->id);
                }
            }

            return $this->reload($transaction->id);
        });
    }

    /** @throws PaymentMismatchException */
    private function assertChargedAmountMatches(Transaction $transaction, ?Money $charged): void
    {
        if ($charged === null || !$charged->equals($transaction->amount)) {
            throw new PaymentMismatchException(sprintf(
                'Stripe cobró %s pero el depósito #%d es por %s.',
                $charged?->format() ?? 'un monto desconocido',
                $transaction->id,
                $transaction->amount->format()
            ));
        }
    }

    private function failureMessageFor(Transaction $transaction, PaymentUpdate $update): ?string
    {
        return match ($update->status) {
            TransactionStatus::FAILED => $update->failureMessage ?? $transaction->failureMessage,
            TransactionStatus::SUCCEEDED, TransactionStatus::PROCESSING => null,
            default => $transaction->failureMessage,
        };
    }

    private function reload(int $transactionId): Transaction
    {
        return $this->transactions->find($transactionId)
            ?? throw new RuntimeException("El depósito #{$transactionId} no existe.");
    }
}
