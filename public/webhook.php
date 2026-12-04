<?php
/**
 * Endpoint de webhooks de Stripe: recibe las notificaciones de cambio de
 * estado de los pagos y actualiza transacciones y billeteras.
 *
 * Pasos:
 *  1. Verificar la firma (Stripe-Signature) con el secreto del endpoint.
 *  2. Registrar el evento en webhook_events. Si ya se procesó, responder
 *     200 sin hacer nada (Stripe puede enviar el mismo evento varias veces).
 *  3. Aplicar el nuevo estado a la transacción (abono idempotente).
 *  4. Responder 200. Si algo falla se responde 500 y Stripe reintenta
 *     automáticamente durante varios días.
 */
define('SKIP_SESSION', true);
require __DIR__ . '/../src/bootstrap.php';

header('Content-Type: application/json');

/** Responde en JSON y termina. */
function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

// Eventos que cambian el estado de un depósito.
const HANDLED_EVENTS = [
    'checkout.session.completed',
    'checkout.session.async_payment_succeeded',
    'checkout.session.async_payment_failed',
    'checkout.session.expired',
    'payment_intent.succeeded',
    'payment_intent.processing',
    'payment_intent.payment_failed',
    'payment_intent.canceled',
];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, ['error' => 'Método no permitido']);
}

// 1. Firma. Se usa el cuerpo crudo: si se decodifica y se vuelve a
//    codificar, la firma ya no coincide.
$payload = (string) file_get_contents('php://input');
$signature = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

try {
    $event = StripeClient::verifyWebhook($payload, $signature, env('STRIPE_WEBHOOK_SECRET'));
} catch (UnexpectedValueException $e) {
    error_log('Webhook rechazado: ' . $e->getMessage());
    respond(400, ['error' => 'Firma inválida']);
}

try {
    // 2. Registro y deduplicación.
    repo()->saveWebhookEvent($event['id'], $event['type'], $payload);
    if (repo()->isWebhookEventProcessed($event['id'])) {
        respond(200, ['received' => true, 'duplicate' => true]);
    }

    // 3. Actualizar la transacción.
    $transaction = null;
    if (in_array($event['type'], HANDLED_EVENTS, true)) {
        $transaction = wallet()->syncFromStripe($event['data']['object']);
    }

    repo()->markWebhookEventProcessed($event['id']);

    // 4. OK
    respond(200, [
        'received'       => true,
        'transaction_id' => $transaction['id'] ?? null,
        'status'         => $transaction['status'] ?? null,
    ]);
} catch (Throwable $e) {
    error_log("Error procesando el webhook {$event['id']}: " . $e);

    try {
        repo()->markWebhookEventFailed($event['id'], $e->getMessage());
    } catch (Throwable) {
        // Si la BD no responde no hay dónde guardar el error; ya quedó en el log.
    }

    respond(500, ['error' => 'No se pudo procesar el evento']);
}
