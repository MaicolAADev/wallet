<?php

declare(strict_types=1);

namespace App\Stripe;

/** Eventos de Stripe que procesa la app. Los demás se registran y se ignoran. */
enum StripeEventType: string
{
    case CHECKOUT_SESSION_COMPLETED = 'checkout.session.completed';
    case CHECKOUT_SESSION_ASYNC_PAYMENT_SUCCEEDED = 'checkout.session.async_payment_succeeded';
    case CHECKOUT_SESSION_ASYNC_PAYMENT_FAILED = 'checkout.session.async_payment_failed';
    case CHECKOUT_SESSION_EXPIRED = 'checkout.session.expired';
    case PAYMENT_INTENT_SUCCEEDED = 'payment_intent.succeeded';
    case PAYMENT_INTENT_PROCESSING = 'payment_intent.processing';
    case PAYMENT_INTENT_PAYMENT_FAILED = 'payment_intent.payment_failed';
    case PAYMENT_INTENT_CANCELED = 'payment_intent.canceled';
    case CHARGE_REFUNDED = 'charge.refunded';
    case CHARGE_DISPUTE_CREATED = 'charge.dispute.created';
    case CHARGE_DISPUTE_CLOSED = 'charge.dispute.closed';
}
