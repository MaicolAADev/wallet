<?php

declare(strict_types=1);

/**
 * Lógica de negocio de los depósitos: crear el pago en Stripe, traducir los
 * estados de Stripe y abonar el saldo a la billetera.
 */
class WalletService
{
    /**
     * @param TransactionRepository $transactions
     * @param UserRepository        $users
     * @param StripeClient          $stripe
     * @param string                $appUrl URL base, sin barra final, para las URLs de retorno de Checkout.
     */
    public function __construct(
        private TransactionRepository $transactions,
        private UserRepository $users,
        private StripeClient $stripe,
        private string $appUrl
    ) {
    }

    /**
     * Registra el depósito como pending y crea la sesión de Stripe Checkout.
     * Se cobra en la moneda de la billetera del usuario.
     *
     * La llave de idempotencia incluye la fecha de creación para que no se
     * repita si la base de datos se recrea y los IDs vuelven a empezar.
     *
     * @param User $user
     * @param int  $amount Monto en centavos.
     * @return string URL de la página de pago de Stripe.
     * @throws StripeApiException Si Stripe no crea la sesión; la transacción queda failed.
     */
    public function startDeposit(User $user, int $amount): string
    {
        $transaction = $this->transactions->create($user->id, $amount, $user->currency);

        try {
            $session = $this->stripe->createCheckoutSession(
                $this->buildCheckoutSession($transaction, $user),
                CHECKOUT_IDEMPOTENCY_PREFIX . $transaction->id . '-' . $transaction->createdAt->format('Uu')
            );
        } catch (StripeApiException $e) {
            $this->transactions->markFailed($transaction->id, $e->getMessage());
            throw $e;
        }

        $this->transactions->attachCheckoutSession($transaction->id, $session['id']);
        return $session['url'];
    }

    /**
     * Convierte lo que escribió el usuario en un ID de Stripe consultable.
     * Acepta un ID de Stripe (pi_..., cs_...) o el número de la transacción local.
     *
     * @param string $input
     * @return string ID de Stripe.
     * @throws InvalidArgumentException Con el mensaje para el usuario si el ID no es válido
     *                                  o la transacción no existe o no tiene ID de Stripe.
     */
    public function resolveStripeId(string $input): string
    {
        $localId = positive_int($input);
        if ($localId === null) {
            if (!StripeClient::isValidId($input)) {
                throw new InvalidArgumentException(label('lookup.invalid_id'));
            }
            return $input;
        }

        $transaction = $this->transactions->find($localId);
        if ($transaction === null) {
            throw new InvalidArgumentException(label('lookup.not_found', ['id' => $localId]));
        }
        return $transaction->stripeId()
            ?? throw new InvalidArgumentException(label('lookup.no_stripe_id', ['id' => $localId]));
    }

    /**
     * Consulta el ID en Stripe y aplica su estado a la transacción local.
     *
     * @param string $stripeId pi_... o cs_...
     * @return Transaction|null Null si el pago no corresponde a ningún depósito de la app.
     * @throws StripeApiException
     */
    public function syncById(string $stripeId): ?Transaction
    {
        return $this->syncFromStripe($this->stripe->retrieve($stripeId));
    }

    /**
     * Actualiza la transacción local a partir de una sesión o un PaymentIntent
     * de Stripe, venga de un webhook o de una consulta a la API.
     *
     * @param array<string, mixed> $object    Objeto de Stripe.
     * @param string|null          $eventType Tipo del evento, si viene de un webhook.
     * @return Transaction|null Null si el objeto no corresponde a ningún depósito de la app.
     */
    public function syncFromStripe(array $object, ?string $eventType = null): ?Transaction
    {
        $transaction = $this->findForStripeObject($object);
        if ($transaction === null) {
            return null;
        }

        return $this->applyStripeStatus(
            $transaction->id,
            self::mapStatus($object, $eventType),
            self::paymentIntentId($object),
            self::failureMessage($object)
        );
    }

    /**
     * Cambia el estado de la transacción y, si quedó exitosa, abona el monto
     * a la billetera una sola vez.
     *
     * La fila se bloquea con SELECT ... FOR UPDATE: si llegan dos webhooks a la
     * vez, el segundo espera al primero y encuentra credited_at lleno. Un
     * depósito exitoso no cambia de estado aunque llegue un evento atrasado.
     *
     * @param int         $transactionId
     * @param string      $newStatus       Estado interno (Transaction::*).
     * @param string|null $paymentIntentId
     * @param string|null $failureMessage
     * @return Transaction Transacción actualizada.
     * @throws RuntimeException Si la transacción no existe.
     */
    public function applyStripeStatus(int $transactionId, string $newStatus, ?string $paymentIntentId = null, ?string $failureMessage = null): Transaction
    {
        $this->transactions->transaction(function () use ($transactionId, $newStatus, $paymentIntentId, $failureMessage) {
            $tx = $this->transactions->findForUpdate($transactionId);
            if ($tx === null) {
                throw new RuntimeException(label('wallet.transaction_not_found', ['id' => $transactionId]));
            }

            if ($tx->isSucceeded()) {
                $newStatus = Transaction::SUCCEEDED;
            }

            $this->transactions->updateStatus(
                $transactionId,
                $newStatus,
                $paymentIntentId,
                $newStatus === Transaction::SUCCEEDED ? null : $failureMessage
            );

            if ($newStatus === Transaction::SUCCEEDED && !$tx->isCredited()) {
                $this->users->addToBalance($tx->userId, $tx->amount);
                $this->transactions->markCredited($transactionId);
            }
        });

        return $this->transactions->find($transactionId);
    }

    /**
     * Busca la transacción local de un objeto de Stripe: primero por la
     * metadata enviada al crear la sesión y, si no está, por los IDs de Stripe.
     * Solo la devuelve si el objeto corresponde de verdad a esa transacción.
     *
     * @param array<string, mixed> $object Objeto de Stripe.
     * @return Transaction|null
     */
    public function findForStripeObject(array $object): ?Transaction
    {
        $id = positive_int($object['metadata']['transaction_id'] ?? $object['client_reference_id'] ?? null);
        if ($id !== null) {
            $transaction = $this->transactions->find($id);
            if ($transaction !== null && self::matches($transaction, $object)) {
                return $transaction;
            }
        }

        $transaction = isset($object['id']) ? $this->transactions->findByStripeId($object['id']) : null;
        return $transaction !== null && self::matches($transaction, $object) ? $transaction : null;
    }

    /**
     * Traduce el estado de una sesión o un PaymentIntent de Stripe al estado interno.
     *
     * @param array<string, mixed> $object    Objeto de Stripe.
     * @param string|null          $eventType Tipo del evento, si viene de un webhook.
     * @return string Estado interno (Transaction::*).
     */
    public static function mapStatus(array $object, ?string $eventType = null): string
    {
        if ($eventType === STRIPE_EVENT_ASYNC_PAYMENT_FAILED) {
            return Transaction::FAILED;
        }

        return $object['object'] === STRIPE_OBJECT_CHECKOUT_SESSION
            ? self::mapSessionStatus($object)
            : self::mapPaymentIntentStatus($object);
    }

    /**
     * Estado interno de una sesión de Checkout. Si la sesión no está pagada y
     * trae el PaymentIntent expandido, decide el PaymentIntent (así un pago
     * rechazado se ve como failed y no como pending).
     *
     * @param array<string, mixed> $session
     * @return string
     */
    private static function mapSessionStatus(array $session): string
    {
        if ($session['status'] === STRIPE_SESSION_EXPIRED) {
            return Transaction::EXPIRED;
        }
        if ($session['status'] === STRIPE_SESSION_COMPLETE && in_array($session['payment_status'], STRIPE_SESSION_PAID_STATUSES, true)) {
            return Transaction::SUCCEEDED;
        }

        $paymentIntent = $session['payment_intent'] ?? null;
        if (is_array($paymentIntent)) {
            return self::mapPaymentIntentStatus($paymentIntent);
        }

        return $session['status'] === STRIPE_SESSION_COMPLETE ? Transaction::PROCESSING : Transaction::PENDING;
    }

    /**
     * Estado interno de un PaymentIntent.
     *
     * @param array<string, mixed> $paymentIntent
     * @return string
     */
    private static function mapPaymentIntentStatus(array $paymentIntent): string
    {
        return match ($paymentIntent['status']) {
            STRIPE_PI_SUCCEEDED  => Transaction::SUCCEEDED,
            STRIPE_PI_PROCESSING => Transaction::PROCESSING,
            STRIPE_PI_CANCELED   => Transaction::CANCELED,
            STRIPE_PI_REQUIRES_PAYMENT_METHOD => empty($paymentIntent['last_payment_error']) ? Transaction::PENDING : Transaction::FAILED,
            default => Transaction::PENDING,
        };
    }

    /**
     * Si el objeto de Stripe corresponde a la transacción: mismos IDs de Stripe
     * (cuando ambos los tienen), mismo monto, misma moneda y mismo usuario.
     * Evita abonar un pago ajeno, por ejemplo uno de una base de datos anterior
     * cuya metadata apunta a un ID que ahora es de otra transacción.
     *
     * @param Transaction          $transaction
     * @param array<string, mixed> $object
     * @return bool
     */
    private static function matches(Transaction $transaction, array $object): bool
    {
        $isSession = $object['object'] === STRIPE_OBJECT_CHECKOUT_SESSION;
        $sessionId = $isSession ? $object['id'] : null;
        $paymentIntentId = self::paymentIntentId($object);
        $amount = $isSession ? ($object['amount_total'] ?? null) : ($object['amount'] ?? null);
        $userId = positive_int($object['metadata']['user_id'] ?? null);

        return ($transaction->stripeSessionId === null || $sessionId === null || $transaction->stripeSessionId === $sessionId)
            && ($transaction->stripePaymentIntentId === null || $paymentIntentId === null || $transaction->stripePaymentIntentId === $paymentIntentId)
            && $amount === $transaction->amount
            && strtolower($object['currency'] ?? '') === $transaction->currency
            && ($userId === null || $userId === $transaction->userId);
    }

    /**
     * ID del PaymentIntent de un objeto de Stripe. En una sesión puede venir
     * como ID (webhook) o como objeto expandido (consulta a la API).
     *
     * @param array<string, mixed> $object
     * @return string|null
     */
    private static function paymentIntentId(array $object): ?string
    {
        if ($object['object'] === STRIPE_OBJECT_PAYMENT_INTENT) {
            return $object['id'];
        }
        $paymentIntent = $object['payment_intent'] ?? null;
        return is_array($paymentIntent) ? $paymentIntent['id'] : $paymentIntent;
    }

    /**
     * Mensaje del último intento de cobro rechazado, si lo hay.
     *
     * @param array<string, mixed> $object
     * @return string|null
     */
    private static function failureMessage(array $object): ?string
    {
        $paymentIntent = $object['object'] === STRIPE_OBJECT_PAYMENT_INTENT ? $object : ($object['payment_intent'] ?? null);
        return is_array($paymentIntent) ? ($paymentIntent['last_payment_error']['message'] ?? null) : null;
    }

    /**
     * Arma los parámetros de la sesión de Checkout que se envía a Stripe.
     * La metadata se repite en el PaymentIntent porque sus eventos no traen
     * la de la sesión.
     *
     * @param Transaction $transaction
     * @param User        $user
     * @return array<string, mixed>
     */
    private function buildCheckoutSession(Transaction $transaction, User $user): array
    {
        $metadata = ['transaction_id' => $transaction->id, 'user_id' => $user->id];

        return [
            'mode'                => CHECKOUT_MODE,
            'client_reference_id' => $transaction->id,
            'customer_email'      => $user->email,
            'line_items'          => [$this->buildLineItem($transaction, $user)],
            'metadata'            => $metadata,
            'payment_intent_data' => ['metadata' => $metadata],
            'success_url'         => $this->url(CHECKOUT_SUCCESS_PATH) . '?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url'          => $this->url(CHECKOUT_CANCEL_PATH) . '?canceled=' . $transaction->id,
        ];
    }

    /**
     * Línea de cobro que el usuario ve en la página de pago de Stripe.
     *
     * @param Transaction $transaction
     * @param User        $user
     * @return array<string, mixed>
     */
    private function buildLineItem(Transaction $transaction, User $user): array
    {
        return [
            'quantity'   => CHECKOUT_QUANTITY,
            'price_data' => [
                'currency'     => $transaction->currency,
                'unit_amount'  => $transaction->amount,
                'product_data' => [
                    'name'        => label('checkout.product_name'),
                    'description' => label('checkout.description', ['id' => $transaction->id, 'name' => $user->name]),
                ],
            ],
        ];
    }

    /**
     * URL absoluta dentro de la app.
     *
     * @param string $path
     * @return string
     */
    private function url(string $path): string
    {
        return $this->appUrl . '/' . $path;
    }
}
