<?php

declare(strict_types=1);

namespace App\Stripe;

use App\Config\Constants;
use App\Exceptions\ConfigurationException;
use App\Stripe\Exceptions\InvalidWebhookException;
use App\Stripe\Objects\StripeEvent;
use UnexpectedValueException;

/**
 * Verifica la firma de los webhooks de Stripe.
 *
 * Header: Stripe-Signature: t=1700000000,v1=abc...,v1=def...
 * La firma v1 es HMAC-SHA256("{t}.{cuerpo crudo}", secreto del endpoint).
 *
 * @see https://docs.stripe.com/webhooks#verify-manually
 */
final class WebhookSignatureVerifier
{
    /**
     * Un secreto vacío o de ejemplo permitiría que cualquiera firmara eventos
     * falsos y marcara depósitos como pagados, así que se rechaza.
     */
    private const SECRET_PATTERN = '/^whsec_[A-Za-z0-9+\/=]{24,}$/';

    public function __construct(
        private readonly string $secret,
        private readonly int $toleranceSeconds = Constants::WEBHOOK_TOLERANCE_SECONDS,
    ) {
        if (preg_match(self::SECRET_PATTERN, $secret) !== 1 || preg_match('/^whsec_x+$/i', $secret) === 1) {
            throw new ConfigurationException(
                'STRIPE_WEBHOOK_SECRET no está configurado. Cópialo de `stripe listen` o del Dashboard (whsec_…).'
            );
        }
    }

    /**
     * @param int|null $now hora actual (para pruebas)
     * @throws InvalidWebhookException
     */
    public function verify(string $payload, string $signatureHeader, ?int $now = null): StripeEvent
    {
        [$timestamp, $signatures] = $this->parseHeader($signatureHeader);

        if (abs(($now ?? time()) - $timestamp) > $this->toleranceSeconds) {
            // Evita que alguien reenvíe un evento viejo capturado (ataque de repetición).
            throw new InvalidWebhookException('El timestamp de la firma está fuera de la tolerancia.');
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $this->secret);
        $isValid = false;
        foreach ($signatures as $signature) {
            // hash_equals compara en tiempo constante (evita ataques de tiempo).
            $isValid = $isValid || hash_equals($expected, $signature);
        }
        if (!$isValid) {
            throw new InvalidWebhookException('La firma no coincide.');
        }

        try {
            return StripeEvent::fromPayload(Payload::fromJson($payload));
        } catch (UnexpectedValueException $e) {
            throw new InvalidWebhookException('El cuerpo del webhook no es un evento válido: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return array{0: int, 1: list<string>} timestamp y firmas v1
     * @throws InvalidWebhookException
     */
    private function parseHeader(string $header): array
    {
        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === []) {
            throw new InvalidWebhookException('El header Stripe-Signature está incompleto.');
        }

        return [$timestamp, $signatures];
    }
}
