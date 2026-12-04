<?php
/**
 * Endpoint de webhooks de Stripe. El procesamiento está en WebhookService.
 */

declare(strict_types=1);

define('SKIP_SESSION', true);
require __DIR__ . '/../src/bootstrap.php';

/**
 * Responde en JSON y termina la petición.
 *
 * @param int                  $status Código HTTP.
 * @param array<string, mixed> $body
 * @return never
 */
function respond(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, ['error' => label('webhook.method_not_allowed')]);
}

$result = webhookService()->handle(
    file_get_contents('php://input') ?: '',
    $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? ''
);

respond($result['status'], $result['body']);
