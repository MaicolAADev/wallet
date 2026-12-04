<?php

declare(strict_types=1);

namespace App\Stripe;

/** Validación del formato de los IDs de Stripe que acepta la app. */
final class StripeId
{
    private const PAYMENT_INTENT_PATTERN = '/^pi_[A-Za-z0-9]+$/';
    private const CHECKOUT_SESSION_PATTERN = '/^cs_(test|live)_[A-Za-z0-9]+$/';

    private function __construct()
    {
    }

    public static function isPaymentIntent(string $id): bool
    {
        return preg_match(self::PAYMENT_INTENT_PATTERN, $id) === 1;
    }

    public static function isCheckoutSession(string $id): bool
    {
        return preg_match(self::CHECKOUT_SESSION_PATTERN, $id) === 1;
    }

    public static function isSupported(string $id): bool
    {
        return self::isPaymentIntent($id) || self::isCheckoutSession($id);
    }
}
