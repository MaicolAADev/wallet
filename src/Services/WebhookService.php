<?php

declare(strict_types=1);

/**
 * Procesa los webhooks de Stripe: verifica la firma, descarta eventos
 * repetidos y aplica el nuevo estado a la transacción.
 */
class WebhookService
{
    /**
     * @param WebhookEventRepository $events
     * @param WalletService          $wallet
     * @param string                 $secret Secreto de firma del endpoint (whsec_...).
     */
    public function __construct(
        private WebhookEventRepository $events,
        private WalletService $wallet,
        private string $secret
    ) {
    }

    /**
     * Procesa un webhook. Devuelve 400 si la firma no es válida, 200 si se
     * procesó o ya estaba procesado, y 500 si falló para que Stripe reintente.
     *
     * @param string $payload   Cuerpo crudo de la petición.
     * @param string $signature Header Stripe-Signature.
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handle(string $payload, string $signature): array
    {
        $event = $this->verify($payload, $signature);
        if ($event === null) {
            return $this->response(400, ['error' => label('webhook.invalid_signature')]);
        }

        try {
            if ($this->isDuplicate($event, $payload)) {
                return $this->response(200, ['received' => true, 'duplicate' => true]);
            }

            $transaction = $this->process($event);
            $this->events->markProcessed($event['id']);

            return $this->response(200, [
                'received'       => true,
                'transaction_id' => $transaction?->id,
                'status'         => $transaction?->status,
            ]);
        } catch (Throwable $e) {
            $this->fail($event['id'], $e);
            return $this->response(500, ['error' => label('webhook.processing_failed')]);
        }
    }

    /**
     * Verifica la firma con el cuerpo crudo de la petición.
     *
     * @param string $payload
     * @param string $signature
     * @return array<string, mixed>|null Evento, o null si la firma no es válida.
     */
    private function verify(string $payload, string $signature): ?array
    {
        try {
            return StripeClient::verifyWebhook($payload, $signature, $this->secret);
        } catch (UnexpectedValueException $e) {
            error_log(label('webhook.rejected_log', ['reason' => $e->getMessage()]));
            return null;
        }
    }

    /**
     * Registra el evento y dice si ya se había procesado.
     *
     * @param array<string, mixed> $event
     * @param string               $payload
     * @return bool
     */
    private function isDuplicate(array $event, string $payload): bool
    {
        $this->events->save($event['id'], $event['type'], $payload);
        return $this->events->isProcessed($event['id']);
    }

    /**
     * Aplica el evento a la transacción local.
     *
     * @param array<string, mixed> $event
     * @return Transaction|null Null si el evento no se maneja o no corresponde a un depósito.
     */
    private function process(array $event): ?Transaction
    {
        if (!in_array($event['type'], STRIPE_HANDLED_EVENTS, true)) {
            return null;
        }
        return $this->wallet->syncFromStripe($event['data']['object'], $event['type']);
    }

    /**
     * Registra el error en el log y en webhook_events. Si la BD no responde,
     * el error queda solo en el log.
     *
     * @param string    $eventId
     * @param Throwable $e
     * @return void
     */
    private function fail(string $eventId, Throwable $e): void
    {
        error_log(label('webhook.failed_log', ['id' => $eventId, 'error' => $e->__toString()]));
        try {
            $this->events->markFailed($eventId, $e->getMessage());
        } catch (Throwable) {
        }
    }

    /**
     * @param int                  $status Código HTTP.
     * @param array<string, mixed> $body
     * @return array{status: int, body: array<string, mixed>}
     */
    private function response(int $status, array $body): array
    {
        return ['status' => $status, 'body' => $body];
    }
}
