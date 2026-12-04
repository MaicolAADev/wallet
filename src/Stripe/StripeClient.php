<?php

declare(strict_types=1);

namespace App\Stripe;

use App\Config\Constants;
use App\Config\StripeConfig;
use App\Exceptions\ConfigurationException;
use App\Stripe\Exceptions\StripeApiException;
use App\Stripe\Objects\CheckoutSession;
use App\Stripe\Objects\PaymentIntent;
use UnexpectedValueException;

/**
 * Cliente mínimo de la API REST de Stripe con cURL (sin el SDK oficial,
 * porque el requisito es PHP puro). Devuelve objetos tipados.
 *
 * @see https://docs.stripe.com/api
 */
final class StripeClient
{
    private const SECRET_KEY_PATTERN = '/^(sk|rk)_(test|live)_[A-Za-z0-9]+$/';

    public function __construct(private readonly StripeConfig $config)
    {
        if (preg_match(self::SECRET_KEY_PATTERN, $config->secretKey) !== 1) {
            throw new ConfigurationException('STRIPE_SECRET_KEY no es una llave secreta de Stripe (sk_test_… o sk_live_…).');
        }
    }

    /**
     * Con la misma llave de idempotencia Stripe devuelve la sesión ya creada
     * en vez de crear otra (protege contra doble clic y reintentos).
     *
     * @throws StripeApiException
     */
    public function createCheckoutSession(CreateCheckoutSessionRequest $request, string $idempotencyKey): CheckoutSession
    {
        return CheckoutSession::fromPayload(
            $this->request('POST', 'checkout/sessions', $request->toParams(), $idempotencyKey)
        );
    }

    /** @throws StripeApiException */
    public function retrieveCheckoutSession(string $id): CheckoutSession
    {
        return CheckoutSession::fromPayload($this->request('GET', 'checkout/sessions/' . rawurlencode($id), [
            'expand' => ['payment_intent.latest_charge'],
        ]));
    }

    /**
     * Cierra una sesión abierta para que ya no se pueda pagar.
     *
     * @throws StripeApiException si la sesión ya no estaba abierta
     */
    public function expireCheckoutSession(string $id): CheckoutSession
    {
        return CheckoutSession::fromPayload(
            $this->request('POST', 'checkout/sessions/' . rawurlencode($id) . '/expire', [], 'expire-' . $id)
        );
    }

    /** @throws StripeApiException */
    public function retrievePaymentIntent(string $id): PaymentIntent
    {
        return PaymentIntent::fromPayload($this->request('GET', 'payment_intents/' . rawurlencode($id), [
            'expand' => ['latest_charge'],
        ]));
    }

    /**
     * Reintenta los errores transitorios, pero solo si repetir la petición es
     * seguro: lecturas (GET) o escrituras con llave de idempotencia.
     *
     * @param array<string, mixed> $params
     * @throws StripeApiException
     */
    private function request(string $method, string $path, array $params = [], ?string $idempotencyKey = null): Payload
    {
        $canRetry = $method === 'GET' || $idempotencyKey !== null;

        for ($attempt = 0; ; $attempt++) {
            try {
                return $this->send($method, $path, $params, $idempotencyKey);
            } catch (StripeApiException $e) {
                if (!$canRetry || !$e->isRetryable() || $attempt >= Constants::STRIPE_MAX_RETRIES) {
                    throw $e;
                }
                usleep(Constants::STRIPE_RETRY_BASE_DELAY_MS * 1000 * (2 ** $attempt));
            }
        }
    }

    /**
     * @param array<string, mixed> $params
     * @throws StripeApiException
     */
    private function send(string $method, string $path, array $params, ?string $idempotencyKey): Payload
    {
        $url = Constants::STRIPE_API_BASE_URL . $path;
        $query = http_build_query($params);
        $headers = [
            'Authorization: Bearer ' . $this->config->secretKey,
            'Stripe-Version: ' . Constants::STRIPE_API_VERSION,
        ];
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => Constants::STRIPE_CONNECT_TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT => Constants::STRIPE_TIMEOUT_SECONDS,
        ];

        if ($method === 'GET') {
            $url .= $query === '' ? '' : '?' . $query;
        } else {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $query;
            if ($idempotencyKey !== null) {
                $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
            }
        }

        $options[CURLOPT_URL] = $url;
        $options[CURLOPT_HTTPHEADER] = $headers;
        if ($this->config->caBundle !== '') {
            $options[CURLOPT_CAINFO] = $this->config->caBundle;
        }

        $curl = curl_init();
        curl_setopt_array($curl, $options);
        $body = curl_exec($curl);
        if (!is_string($body)) {
            throw StripeApiException::network(curl_error($curl));
        }
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);

        try {
            $payload = Payload::fromJson($body);
        } catch (UnexpectedValueException) {
            throw new StripeApiException("Respuesta inválida de Stripe (HTTP {$status}).", $status);
        }

        if ($status >= 400) {
            $message = $payload->optionalObject('error')?->optionalString('message') ?? 'Error desconocido de Stripe.';
            throw new StripeApiException($message, $status);
        }

        return $payload;
    }
}
