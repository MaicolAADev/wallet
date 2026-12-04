<?php

declare(strict_types=1);

namespace App\Config;

/**
 * Credenciales de Stripe. El formato de cada llave lo valida la clase que
 * la usa (StripeClient, WebhookSignatureVerifier) cuando se necesita, para
 * que la app pueda arrancar antes de tener el secreto del webhook.
 */
final class StripeConfig
{
    public function __construct(
        public readonly string $secretKey,
        public readonly string $webhookSecret,
        public readonly string $caBundle,
    ) {
    }
}
