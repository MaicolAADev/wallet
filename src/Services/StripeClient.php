<?php

declare(strict_types=1);

/**
 * Cliente de la API REST de Stripe con cURL, sin el SDK oficial.
 * Documentación: https://docs.stripe.com/api
 */
class StripeClient
{
    /**
     * @param string $secretKey Llave secreta (sk_test_...).
     * @param string $caBundle  Ruta del bundle de certificados CA, o '' para usar el del sistema.
     */
    public function __construct(
        private string $secretKey,
        private string $caBundle = ''
    ) {
    }

    /**
     * Si el ID tiene formato de PaymentIntent o de sesión de Checkout.
     *
     * @param string $id
     * @return bool
     */
    public static function isValidId(string $id): bool
    {
        return preg_match(STRIPE_ID_PATTERN, $id) === 1;
    }

    /**
     * Crea una sesión de Stripe Checkout.
     *
     * @param array<string, mixed> $params         Parámetros de la sesión.
     * @param string|null          $idempotencyKey Con la misma llave, Stripe devuelve la sesión ya creada.
     * @return array<string, mixed> Sesión creada.
     * @throws StripeApiException
     */
    public function createCheckoutSession(array $params, ?string $idempotencyKey = null): array
    {
        return $this->request('POST', 'checkout/sessions', $params, $idempotencyKey);
    }

    /**
     * Consulta un PaymentIntent o una sesión según el prefijo del ID.
     *
     * @param string $id pi_... o cs_...
     * @return array<string, mixed>
     * @throws StripeApiException
     */
    public function retrieve(string $id): array
    {
        return str_starts_with($id, STRIPE_PAYMENT_INTENT_PREFIX)
            ? $this->retrievePaymentIntent($id)
            : $this->retrieveCheckoutSession($id);
    }

    /**
     * Consulta una sesión de Checkout con su PaymentIntent y el último cargo.
     *
     * @param string $id cs_...
     * @return array<string, mixed>
     * @throws StripeApiException
     */
    public function retrieveCheckoutSession(string $id): array
    {
        return $this->request('GET', 'checkout/sessions/' . rawurlencode($id), [
            'expand' => ['payment_intent.latest_charge'],
        ]);
    }

    /**
     * Consulta un PaymentIntent con su último cargo.
     *
     * @param string $id pi_...
     * @return array<string, mixed>
     * @throws StripeApiException
     */
    public function retrievePaymentIntent(string $id): array
    {
        return $this->request('GET', 'payment_intents/' . rawurlencode($id), [
            'expand' => ['latest_charge'],
        ]);
    }

    /**
     * Verifica la firma de un webhook y devuelve el evento.
     *
     * El header Stripe-Signature trae t=timestamp y una o más firmas v1, que
     * son HMAC-SHA256 de "{t}.{body}" con el secreto del endpoint. Un timestamp
     * viejo se rechaza para evitar que se reenvíe un evento capturado.
     *
     * @param string $payload   Cuerpo crudo de la petición.
     * @param string $header    Valor del header Stripe-Signature.
     * @param string $secret    Secreto del endpoint (whsec_...).
     * @param int    $tolerance Segundos de diferencia permitidos.
     * @return array<string, mixed> Evento decodificado.
     * @throws UnexpectedValueException Si la firma o el evento no son válidos.
     */
    public static function verifyWebhook(string $payload, string $header, string $secret, int $tolerance = WEBHOOK_TOLERANCE_SECONDS): array
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't') {
                $timestamp = filter_var($value, FILTER_VALIDATE_INT) ?: null;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === []) {
            throw new UnexpectedValueException(label('webhook.signature_incomplete'));
        }
        if (abs(time() - $timestamp) > $tolerance) {
            throw new UnexpectedValueException(label('webhook.signature_expired'));
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        $valid = false;
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                $valid = true;
                break;
            }
        }
        if (!$valid) {
            throw new UnexpectedValueException(label('webhook.signature_mismatch'));
        }

        $event = json_decode($payload, true);
        if (!is_array($event) || !isset($event['id'], $event['type'], $event['data']['object'])) {
            throw new UnexpectedValueException(label('webhook.invalid_event'));
        }
        return $event;
    }

    /**
     * Ejecuta una petición a la API.
     *
     * @param string               $method         GET o POST.
     * @param string               $path           Ruta relativa a la API, por ejemplo 'checkout/sessions'.
     * @param array<string, mixed> $params         Se envían como form-urlencoded.
     * @param string|null          $idempotencyKey Solo para POST.
     * @return array<string, mixed> Respuesta decodificada.
     * @throws StripeApiException Si hay error de red o Stripe responde 4xx/5xx.
     */
    private function request(string $method, string $path, array $params = [], ?string $idempotencyKey = null): array
    {
        $url = STRIPE_API_URL . $path;
        $query = http_build_query($params);
        $headers = [
            'Authorization: Bearer ' . $this->secretKey,
            'Stripe-Version: ' . STRIPE_API_VERSION,
        ];

        $ch = curl_init();
        if ($method === 'GET') {
            $url .= $query !== '' ? '?' . $query : '';
        } else {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $query);
            if ($idempotencyKey !== null) {
                $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
            }
        }

        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => STRIPE_CONNECT_TIMEOUT,
            CURLOPT_TIMEOUT        => STRIPE_REQUEST_TIMEOUT,
        ]);
        if ($this->caBundle !== '') {
            curl_setopt($ch, CURLOPT_CAINFO, $this->caBundle);
        }

        $body = curl_exec($ch);
        if (!is_string($body)) {
            throw new StripeApiException(label('stripe.connection_failed', ['error' => curl_error($ch)]));
        }

        $httpCode = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new StripeApiException(label('stripe.invalid_response', ['code' => $httpCode]));
        }
        if ($httpCode >= 400) {
            throw new StripeApiException($data['error']['message'] ?? label('stripe.unknown_error'), $httpCode);
        }

        return $data;
    }
}
