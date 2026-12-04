<?php

declare(strict_types=1);

namespace App\Stripe;

use App\Enums\TransactionStatus;
use App\Stripe\Objects\CheckoutSession;
use App\Stripe\Objects\PaymentIntent;

/** Traduce los estados de Stripe al estado interno del depósito. */
final class StatusMapper
{
    private function __construct()
    {
    }

    /**
     * open | complete (+ payment_status paid/unpaid) | expired
     *
     * Ojo: cuando falla un pago asíncrono la sesión sigue "complete" y
     * "unpaid", igual que mientras está en proceso. Por eso el evento
     * checkout.session.async_payment_failed se mapea por tipo de evento
     * (ver StripeWebhookService) y no con este método.
     */
    public static function fromCheckoutSession(CheckoutSession $session): TransactionStatus
    {
        return match (true) {
            $session->isExpired() => TransactionStatus::EXPIRED,
            $session->isComplete() && $session->isPaid() => TransactionStatus::SUCCEEDED,
            $session->isComplete() => TransactionStatus::PROCESSING,
            // Sesión abierta: si se expandió el PaymentIntent, él dice si el último intento falló.
            $session->paymentIntent !== null => self::fromPaymentIntent($session->paymentIntent),
            default => TransactionStatus::PENDING,
        };
    }

    /** requires_* | processing | succeeded | canceled */
    public static function fromPaymentIntent(PaymentIntent $intent): TransactionStatus
    {
        return match ($intent->status) {
            PaymentIntent::STATUS_SUCCEEDED => TransactionStatus::SUCCEEDED,
            PaymentIntent::STATUS_PROCESSING => TransactionStatus::PROCESSING,
            PaymentIntent::STATUS_CANCELED => TransactionStatus::CANCELED,
            PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD => $intent->lastPaymentError !== null
                ? TransactionStatus::FAILED
                : TransactionStatus::PENDING,
            default => TransactionStatus::PENDING,
        };
    }
}
