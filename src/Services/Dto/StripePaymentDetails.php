<?php

declare(strict_types=1);

namespace App\Services\Dto;

use App\Enums\TransactionStatus;
use App\Models\Money;
use App\Stripe\Objects\CardDetails;
use App\Stripe\Objects\CheckoutSession;
use App\Stripe\Objects\PaymentIntent;
use App\Stripe\StatusMapper;

/**
 * Datos de un pago en Stripe para la pantalla de consulta. Unifica la
 * sesión de Checkout y el PaymentIntent, que traen los datos en campos
 * distintos, para que la vista no tenga que saber de dónde vino cada uno.
 */
final class StripePaymentDetails
{
    public function __construct(
        public readonly bool $isCheckoutSession,
        public readonly string $id,
        public readonly string $stripeStatus,
        public readonly ?string $paymentStatus,
        public readonly TransactionStatus $mappedStatus,
        public readonly ?Money $amount,
        public readonly ?Money $amountReceived,
        public readonly int $createdAt,
        public readonly ?int $expiresAt,
        public readonly ?string $customerEmail,
        public readonly ?CardDetails $card,
        public readonly ?string $paymentIntentId,
        public readonly ?string $lastPaymentError,
    ) {
    }

    public static function fromStripeObject(CheckoutSession|PaymentIntent $object): self
    {
        return $object instanceof CheckoutSession
            ? self::fromCheckoutSession($object)
            : self::fromPaymentIntent($object);
    }

    private static function fromCheckoutSession(CheckoutSession $session): self
    {
        $intent = $session->paymentIntent;

        return new self(
            isCheckoutSession: true,
            id: $session->id,
            stripeStatus: $session->status,
            paymentStatus: $session->paymentStatus,
            mappedStatus: StatusMapper::fromCheckoutSession($session),
            amount: $session->totalAmount(),
            amountReceived: $intent?->receivedAmount(),
            createdAt: $session->createdAt,
            expiresAt: $session->isOpen() ? $session->expiresAt : null,
            customerEmail: $session->customerEmail ?? $intent?->latestCharge?->billingEmail,
            card: $intent?->latestCharge?->card,
            paymentIntentId: $session->paymentIntentId,
            lastPaymentError: $intent?->lastPaymentError,
        );
    }

    private static function fromPaymentIntent(PaymentIntent $intent): self
    {
        return new self(
            isCheckoutSession: false,
            id: $intent->id,
            stripeStatus: $intent->status,
            paymentStatus: null,
            mappedStatus: StatusMapper::fromPaymentIntent($intent),
            amount: $intent->totalAmount(),
            amountReceived: $intent->receivedAmount(),
            createdAt: $intent->createdAt,
            expiresAt: null,
            customerEmail: $intent->latestCharge?->billingEmail,
            card: $intent->latestCharge?->card,
            paymentIntentId: null,
            lastPaymentError: $intent->lastPaymentError,
        );
    }

    public function typeLabel(): string
    {
        return $this->isCheckoutSession ? 'Checkout Session' : 'PaymentIntent';
    }
}
