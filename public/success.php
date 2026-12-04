<?php
/**
 * Página de retorno después de pagar en Stripe Checkout.
 *
 * Solo informa el estado. No abona nada: llegar a esta URL no prueba
 * que el pago se hizo (cualquiera puede escribirla en el navegador).
 * El abono lo hace el webhook, que viene firmado por Stripe.
 */
require __DIR__ . '/../src/bootstrap.php';

$sessionId = (string) ($_GET['session_id'] ?? '');
$session = null;
$local = null;
$error = null;

if (!preg_match('/^cs_(test|live)_[A-Za-z0-9]+$/', $sessionId)) {
    $error = 'Falta el ID de la sesión de pago o no es válido.';
} else {
    try {
        $session = stripe()->retrieveCheckoutSession($sessionId);
        $local = wallet()->findForStripeObject($session);
    } catch (StripeApiException $e) {
        $error = 'No se pudo consultar el pago en Stripe: ' . $e->getMessage();
    }
}

render('success', [
    'sessionId' => $sessionId,
    'session'   => $session,
    'local'     => $local,
    'paid'      => $session !== null && WalletService::mapStatus($session) === 'succeeded',
    'error'     => $error,
]);
