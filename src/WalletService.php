<?php
/**
 * Lógica de negocio de billeteras y transacciones.
 *
 * No tiene SQL: los datos los lee y guarda WalletRepository.
 *
 * Toda modificación de saldo pasa por applyStripeStatus(), que es la
 * única función que suma dinero a una billetera y garantiza que cada
 * transacción se abone una sola vez, aunque el webhook llegue repetido
 * o se pulse "Sincronizar" varias veces.
 */

declare(strict_types=1);

class WalletService
{
    public function __construct(private WalletRepository $repo)
    {
    }

    /**
     * Actualiza la transacción local a partir de un objeto de Stripe
     * (checkout.session o payment_intent), venga de un webhook o de una
     * consulta a la API.
     *
     * @return array|null La transacción actualizada, o null si el objeto
     *                    no corresponde a ningún depósito de esta app.
     */
    public function syncFromStripe(array $object): ?array
    {
        $transaction = $this->findForStripeObject($object);
        if ($transaction === null) {
            return null;
        }

        $paymentIntentId = null;
        $failureMessage = null;

        if ($object['object'] === 'checkout.session') {
            $pi = $object['payment_intent'] ?? null;
            // Puede venir como ID (webhook) o como objeto expandido (consulta).
            $paymentIntentId = is_array($pi) ? $pi['id'] : $pi;
            if (is_array($pi)) {
                $failureMessage = $pi['last_payment_error']['message'] ?? null;
            }
        } elseif ($object['object'] === 'payment_intent') {
            $paymentIntentId = $object['id'];
            $failureMessage = $object['last_payment_error']['message'] ?? null;
        }

        return $this->applyStripeStatus(
            (int) $transaction['id'],
            self::mapStatus($object),
            $paymentIntentId,
            $failureMessage
        );
    }

    /**
     * Cambia el estado de la transacción y, si quedó exitosa, abona el
     * monto a la billetera una única vez.
     *
     * Todo ocurre dentro de una transacción de BD con SELECT ... FOR UPDATE:
     * si llegan dos webhooks a la vez para el mismo pago, el segundo espera
     * al primero y ya encuentra credited_at lleno, así que no vuelve a abonar.
     */
    public function applyStripeStatus(int $transactionId, string $newStatus, ?string $paymentIntentId = null, ?string $failureMessage = null): array
    {
        $this->repo->transaction(function () use ($transactionId, $newStatus, $paymentIntentId, $failureMessage) {
            $tx = $this->repo->findTransactionForUpdate($transactionId);
            if ($tx === null) {
                throw new RuntimeException("La transacción #{$transactionId} no existe");
            }

            // Un depósito exitoso ya está abonado: no se retrocede su estado
            // aunque después llegue un evento atrasado (p. ej. un intento fallido
            // previo con otra tarjeta). Solo se completa el ID del PaymentIntent.
            if ($tx['status'] === 'succeeded') {
                $newStatus = 'succeeded';
            }

            $this->repo->updateTransactionStatus(
                $transactionId,
                $newStatus,
                $paymentIntentId,
                $newStatus === 'succeeded' ? null : $failureMessage
            );

            if ($newStatus === 'succeeded' && $tx['credited_at'] === null) {
                $this->repo->addToBalance((int) $tx['user_id'], (int) $tx['amount']);
                $this->repo->markTransactionCredited($transactionId);
            }
        });

        return $this->repo->findTransaction($transactionId);
    }

    /**
     * Encuentra la transacción local de un objeto de Stripe. Primero por la
     * metadata que se envió al crear la sesión y, si no está, por los IDs.
     */
    public function findForStripeObject(array $object): ?array
    {
        $id = $object['metadata']['transaction_id'] ?? $object['client_reference_id'] ?? null;
        if ($id !== null && ctype_digit((string) $id)) {
            $tx = $this->repo->findTransaction((int) $id);
            if ($tx !== null) {
                return $tx;
            }
        }
        return isset($object['id']) ? $this->repo->findTransactionByStripeId($object['id']) : null;
    }

    /**
     * Traduce el estado de un objeto de Stripe al estado interno.
     *
     *  checkout.session: open | complete (+ payment_status paid/unpaid) | expired
     *  payment_intent:   requires_* | processing | succeeded | canceled
     */
    public static function mapStatus(array $object): string
    {
        if ($object['object'] === 'checkout.session') {
            return match (true) {
                $object['status'] === 'expired' => 'expired',
                $object['status'] === 'complete' && in_array($object['payment_status'], ['paid', 'no_payment_required'], true) => 'succeeded',
                // Pago completado pero con método asíncrono que aún no confirma.
                $object['status'] === 'complete' => 'processing',
                default => 'pending',
            };
        }

        return match ($object['status']) {
            'succeeded'  => 'succeeded',
            'processing' => 'processing',
            'canceled'   => 'canceled',
            // Si tiene error, el último intento de cobro fue rechazado.
            'requires_payment_method' => !empty($object['last_payment_error']) ? 'failed' : 'pending',
            default => 'pending',
        };
    }
}
