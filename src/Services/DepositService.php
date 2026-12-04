<?php

declare(strict_types=1);

namespace App\Services;

use App\Config\Constants;
use App\Enums\Currency;
use App\Enums\TransactionStatus;
use App\Exceptions\DuplicateDepositException;
use App\Exceptions\PaymentMismatchException;
use App\Exceptions\ValidationException;
use App\Http\Paths;
use App\Http\UrlGenerator;
use App\Models\Money;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Repositories\TransactionRepository;
use App\Repositories\WalletRepository;
use App\Services\Dto\DepositConfirmation;
use App\Services\Dto\DepositLimits;
use App\Stripe\CreateCheckoutSessionRequest;
use App\Stripe\Exceptions\StripeApiException;
use App\Stripe\StripeClient;
use App\Stripe\StripeId;
use InvalidArgumentException;

/**
 * Flujo de un depósito: crear la sesión de Checkout, procesar el regreso
 * desde Stripe y la cancelación.
 *
 * El saldo nunca se suma aquí directamente: lo hace PaymentSyncService
 * cuando Stripe confirma el pago.
 */
final class DepositService
{
    public const FIELD_USER = 'user_id';
    public const FIELD_AMOUNT = 'amount';
    public const FIELD_FORM = 'form';

    public function __construct(
        private readonly WalletRepository $wallets,
        private readonly TransactionRepository $transactions,
        private readonly StripeClient $stripe,
        private readonly PaymentSyncService $payments,
        private readonly UrlGenerator $urls,
    ) {
    }

    /**
     * Token del formulario. Se usa como llave de idempotencia: si el mismo
     * formulario se envía dos veces, no se crea un segundo depósito.
     */
    public function newFormToken(): string
    {
        return bin2hex(random_bytes(Constants::DEPOSIT_FORM_TOKEN_BYTES));
    }

    public function limitsFor(Currency $currency): DepositLimits
    {
        return new DepositLimits(
            $currency,
            Money::ofMinor($currency->stripeMinimumAmount(), $currency),
            Money::ofMajor(Constants::MAX_DEPOSIT_MAJOR_UNITS, $currency),
        );
    }

    /**
     * @param list<Wallet> $wallets
     * @return list<DepositLimits> un elemento por cada moneda distinta
     */
    public function limitsForWallets(array $wallets): array
    {
        $limits = [];
        foreach ($wallets as $wallet) {
            $limits[$wallet->currency()->value] ??= $this->limitsFor($wallet->currency());
        }
        return array_values($limits);
    }

    /**
     * Registra el depósito como pendiente y crea la sesión de Checkout.
     *
     * @return string URL de la página de pago de Stripe
     * @throws ValidationException       datos inválidos
     * @throws DuplicateDepositException el formulario ya se había procesado
     * @throws StripeApiException        Stripe no pudo crear la sesión
     */
    public function start(int $userId, string $amountInput, string $formToken): string
    {
        [$wallet, $amount] = $this->validate($userId, $amountInput, $formToken);

        $transaction = $this->transactions->createOrFind($wallet->owner->id, $amount, $formToken);
        if ($transaction->userId !== $wallet->owner->id || !$transaction->amount->equals($amount)) {
            throw ValidationException::forField(
                self::FIELD_FORM,
                'Este formulario ya se envió con otros datos. Recarga la página para hacer un depósito nuevo.'
            );
        }
        if ($transaction->status !== TransactionStatus::PENDING) {
            throw new DuplicateDepositException($transaction);
        }

        try {
            // Misma llave en cada reenvío: Stripe devuelve la sesión ya creada.
            $session = $this->stripe->createCheckoutSession(
                $this->checkoutRequest($transaction, $wallet),
                'deposit-' . $formToken
            );
        } catch (StripeApiException $e) {
            $this->transactions->markFailed($transaction->id, $e->getMessage());
            throw $e;
        }

        $this->transactions->attachCheckoutSession($transaction->id, $session->id);

        if ($session->url === null) {
            throw new DuplicateDepositException($transaction);
        }
        return $session->url;
    }

    /**
     * Consulta la sesión al volver de Stripe y aplica su estado. La respuesta
     * viene de la API con la llave secreta, así que es tan confiable como un
     * webhook: el saldo se actualiza sin esperar a que llegue.
     *
     * @throws ValidationException | StripeApiException | PaymentMismatchException
     */
    public function confirm(string $sessionId): DepositConfirmation
    {
        if (!StripeId::isCheckoutSession($sessionId)) {
            throw ValidationException::forField('session_id', 'Falta el ID de la sesión de pago o no es válido.');
        }

        $session = $this->stripe->retrieveCheckoutSession($sessionId);
        return new DepositConfirmation($session, $this->payments->syncCheckoutSession($session));
    }

    /**
     * El usuario volvió desde Stripe sin pagar: se cierra la sesión para que
     * el depósito no quede pendiente 24 horas.
     *
     * @throws StripeApiException | PaymentMismatchException
     */
    public function cancel(int $transactionId): ?Transaction
    {
        $transaction = $this->transactions->find($transactionId);
        if ($transaction === null || $transaction->stripeSessionId === null
            || !in_array($transaction->status, [TransactionStatus::PENDING, TransactionStatus::FAILED], true)) {
            return $transaction;
        }

        try {
            $session = $this->stripe->expireCheckoutSession($transaction->stripeSessionId);
        } catch (StripeApiException) {
            // La sesión ya no estaba abierta (se pagó o expiró): se usa su estado real.
            $session = $this->stripe->retrieveCheckoutSession($transaction->stripeSessionId);
        }

        return $this->payments->syncCheckoutSession(
            $session,
            $session->isExpired() ? TransactionStatus::CANCELED : null
        );
    }

    /**
     * @return array{0: Wallet, 1: Money}
     * @throws ValidationException
     */
    private function validate(int $userId, string $amountInput, string $formToken): array
    {
        $errors = [];
        $amount = null;

        $wallet = $this->wallets->findByUserId($userId);
        if ($wallet === null) {
            $errors[self::FIELD_USER] = 'Selecciona un usuario válido.';
        } else {
            try {
                $amount = Money::parse($amountInput, $wallet->currency());
                $limits = $this->limitsFor($wallet->currency());
                if (!$limits->allows($amount)) {
                    $errors[self::FIELD_AMOUNT] = "El monto debe estar entre {$limits->minimum->format()} y {$limits->maximum->format()}.";
                }
            } catch (InvalidArgumentException $e) {
                $errors[self::FIELD_AMOUNT] = $e->getMessage();
            }
        }

        if (strlen($formToken) !== Constants::DEPOSIT_FORM_TOKEN_BYTES * 2 || !ctype_xdigit($formToken)) {
            $errors[self::FIELD_FORM] = 'El formulario no es válido. Recarga la página e intenta de nuevo.';
        }

        if ($errors !== [] || $wallet === null || $amount === null) {
            throw new ValidationException($errors);
        }

        return [$wallet, $amount];
    }

    private function checkoutRequest(Transaction $transaction, Wallet $wallet): CreateCheckoutSessionRequest
    {
        return new CreateCheckoutSessionRequest(
            transactionId: $transaction->id,
            userId: $wallet->owner->id,
            amount: $transaction->amount,
            customerEmail: $wallet->owner->email,
            description: "Depósito #{$transaction->id} para {$wallet->owner->name}",
            // {CHECKOUT_SESSION_ID} va literal (sin codificar): Stripe lo reemplaza por el ID real.
            successUrl: $this->urls->absolute(Paths::DEPOSIT_SUCCESS) . '?session_id={CHECKOUT_SESSION_ID}',
            cancelUrl: $this->urls->absolute(Paths::DEPOSIT_CANCEL, ['transaction' => $transaction->id]),
        );
    }
}
