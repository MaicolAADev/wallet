<?php
/**
 * Cliente mínimo de la API REST de Stripe usando cURL (sin el SDK oficial,
 * porque el requisito es PHP puro).
 *
 * Stripe recibe los parámetros como application/x-www-form-urlencoded con
 * notación de corchetes (line_items[0][price_data][currency]=usd), que es
 * exactamente lo que genera http_build_query() con arreglos anidados.
 *
 * Documentación: https://docs.stripe.com/api
 */

declare(strict_types=1);

class StripeApiException extends RuntimeException
{
}

class StripeClient
{
    private const BASE_URL = 'https://api.stripe.com/v1/';

    /** Versión de la API fijada para que la forma de las respuestas no cambie sin aviso. */
    private const API_VERSION = '2024-06-20';

    public function __construct(
        private string $secretKey,
        private string $caBundle = ''
    ) {
    }

    /**
     * Crea una sesión de Stripe Checkout (página de pago hospedada por Stripe).
     *
     * @param string|null $idempotencyKey Si se reintenta la misma petición con la
     *        misma llave, Stripe devuelve la sesión ya creada en vez de crear otra.
     */
    public function createCheckoutSession(array $params, ?string $idempotencyKey = null): array
    {
        return $this->request('POST', 'checkout/sessions', $params, $idempotencyKey);
    }

    /** Consulta una sesión de Checkout (cs_...) junto con su PaymentIntent y el cargo. */
    public function retrieveCheckoutSession(string $id): array
    {
        return $this->request('GET', 'checkout/sessions/' . rawurlencode($id), [
            'expand' => ['payment_intent.latest_charge'],
        ]);
    }

    /** Consulta un PaymentIntent (pi_...) junto con su último cargo. */
    public function retrievePaymentIntent(string $id): array
    {
        return $this->request('GET', 'payment_intents/' . rawurlencode($id), [
            'expand' => ['latest_charge'],
        ]);
    }

    /**
     * Verifica la firma de un webhook y devuelve el evento decodificado.
     *
     * Stripe envía el header:  Stripe-Signature: t=1700000000,v1=abc...,v1=def...
     * La firma v1 es HMAC-SHA256("{t}.{body crudo}", secreto del endpoint).
     * También se valida que el timestamp sea reciente para evitar que alguien
     * reenvíe un evento viejo capturado (ataque de repetición).
     *
     * @throws UnexpectedValueException si la firma no es válida.
     */
    public static function verifyWebhook(string $payload, string $header, string $secret, int $tolerance = 300): array
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't') {
                $timestamp = (int) $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === []) {
            throw new UnexpectedValueException('Header Stripe-Signature incompleto');
        }
        if (abs(time() - $timestamp) > $tolerance) {
            throw new UnexpectedValueException('El timestamp de la firma está fuera de la tolerancia');
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        $valid = false;
        foreach ($signatures as $signature) {
            // hash_equals compara en tiempo constante (evita ataques de tiempo).
            if (hash_equals($expected, $signature)) {
                $valid = true;
                break;
            }
        }
        if (!$valid) {
            throw new UnexpectedValueException('La firma no coincide');
        }

        $event = json_decode($payload, true);
        if (!is_array($event) || !isset($event['id'], $event['type'], $event['data']['object'])) {
            throw new UnexpectedValueException('El cuerpo del webhook no es un evento válido');
        }
        return $event;
    }

    /**
     * Ejecuta una petición a la API y devuelve la respuesta como arreglo.
     *
     * @throws StripeApiException si hay error de red o Stripe responde 4xx/5xx.
     */
    private function request(string $method, string $path, array $params = [], ?string $idempotencyKey = null): array
    {
        $url = self::BASE_URL . $path;
        $query = http_build_query($params);
        $headers = [
            'Authorization: Bearer ' . $this->secretKey,
            'Stripe-Version: ' . self::API_VERSION,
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
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 30,
        ]);
        if ($this->caBundle !== '') {
            curl_setopt($ch, CURLOPT_CAINFO, $this->caBundle);
        }

        $body = curl_exec($ch);
        if ($body === false) {
            throw new StripeApiException('No se pudo conectar con Stripe: ' . curl_error($ch));
        }

        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $data = json_decode((string) $body, true);
        if (!is_array($data)) {
            throw new StripeApiException("Respuesta inválida de Stripe (HTTP {$httpCode})");
        }
        if ($httpCode >= 400) {
            $message = $data['error']['message'] ?? 'Error desconocido';
            throw new StripeApiException($message, $httpCode);
        }

        return $data;
    }
}
