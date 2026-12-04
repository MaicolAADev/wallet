<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Request;
use App\Http\Response;
use App\Services\StripeWebhookService;
use App\Stripe\Exceptions\InvalidWebhookException;
use App\Support\Logger;
use Closure;
use Throwable;

/**
 * Endpoint de webhooks de Stripe. Responde JSON:
 *  - 200 si el evento se procesó, se ignoró o ya se había procesado.
 *  - 400 si la firma no es válida.
 *  - 500 si algo falló; Stripe reintenta automáticamente durante varios días.
 */
final class StripeWebhookController
{
    /**
     * El servicio se construye al usarse: si falta el secreto del webhook,
     * el error se registra y se responde 500 en JSON, no como página HTML.
     *
     * @param Closure(): StripeWebhookService $webhooks
     */
    public function __construct(
        private readonly Closure $webhooks,
        private readonly Logger $logger,
    ) {
    }

    public function handle(Request $request): Response
    {
        try {
            $result = ($this->webhooks)()->handle($request->body(), $request->header('Stripe-Signature'));
            return Response::json($result->toResponseBody());
        } catch (InvalidWebhookException $e) {
            $this->logger->warning('Webhook rechazado: ' . $e->getMessage());
            return Response::json(['error' => 'Firma inválida'], 400);
        } catch (Throwable $e) {
            $this->logger->error('Error procesando un webhook de Stripe', $e);
            return Response::json(['error' => 'No se pudo procesar el evento'], 500);
        }
    }
}
