<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\PaymentMismatchException;
use App\Exceptions\ValidationException;
use App\Models\Transaction;
use App\Repositories\TransactionRepository;
use App\Services\Dto\PaymentLookupResult;
use App\Services\Dto\StripePaymentDetails;
use App\Stripe\Exceptions\StripeApiException;
use App\Stripe\Objects\CheckoutSession;
use App\Stripe\Objects\PaymentIntent;
use App\Stripe\StripeClient;
use App\Stripe\StripeId;

/** Consulta del estado de un pago en la API de Stripe y sincronización manual. */
final class PaymentLookupService
{
    private const MAX_LOCAL_ID_DIGITS = 9;

    public function __construct(
        private readonly TransactionRepository $transactions,
        private readonly StripeClient $stripe,
        private readonly PaymentSyncService $payments,
    ) {
    }

    /**
     * @param string $query ID de PaymentIntent (pi_...), de sesión (cs_...) o número de depósito local
     */
    public function lookup(string $query): PaymentLookupResult
    {
        $query = trim($query);
        if ($query === '') {
            return PaymentLookupResult::empty();
        }

        $transaction = null;
        $stripeId = $query;

        if (ctype_digit($query)) {
            $transaction = strlen($query) <= self::MAX_LOCAL_ID_DIGITS ? $this->transactions->find((int) $query) : null;
            if ($transaction === null) {
                return PaymentLookupResult::failed($query, "No existe la transacción #{$query}.");
            }
            $stripeId = $transaction->stripeReference();
            if ($stripeId === null) {
                return PaymentLookupResult::failed(
                    $query,
                    "La transacción #{$query} no tiene ID de Stripe: la sesión de pago no se llegó a crear.",
                    $transaction
                );
            }
        } elseif (!StripeId::isSupported($query)) {
            return PaymentLookupResult::failed(
                $query,
                'El ID no tiene un formato válido. Debe empezar por pi_, cs_test_ o cs_live_, o ser un número de transacción.'
            );
        }

        try {
            $object = $this->fetch($stripeId);
        } catch (StripeApiException $e) {
            return PaymentLookupResult::failed(
                $query,
                $e->isNotFound() ? 'Stripe no encontró ninguna transacción con ese ID.' : 'Stripe respondió con un error: ' . $e->getMessage(),
                $transaction
            );
        }

        return PaymentLookupResult::found(
            $query,
            StripePaymentDetails::fromStripeObject($object),
            $transaction ?? $this->payments->findTransactionFor($object)
        );
    }

    /**
     * Aplica al depósito local el estado actual del pago en Stripe (por
     * ejemplo, si el webhook no llegó). Usa la misma lógica que el webhook.
     *
     * @return Transaction|null null si el pago no corresponde a ningún depósito de la app
     * @throws ValidationException | StripeApiException | PaymentMismatchException
     */
    public function sync(string $stripeId): ?Transaction
    {
        if (!StripeId::isSupported($stripeId)) {
            throw ValidationException::forField('id', 'El ID de Stripe no es válido.');
        }

        return $this->payments->syncStripeObject($this->fetch($stripeId));
    }

    /** @throws StripeApiException */
    private function fetch(string $stripeId): CheckoutSession|PaymentIntent
    {
        return StripeId::isPaymentIntent($stripeId)
            ? $this->stripe->retrievePaymentIntent($stripeId)
            : $this->stripe->retrieveCheckoutSession($stripeId);
    }
}
