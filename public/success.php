<?php
/**
 * Retorno desde Stripe Checkout. Solo muestra el estado; no abona nada,
 * porque el abono lo hace el webhook firmado por Stripe.
 */

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$sessionId = input_string('session_id');
$session = null;
$local = null;
$error = null;

if (!preg_match(STRIPE_SESSION_ID_PATTERN, $sessionId)) {
    $error = label('success.invalid_session');
} else {
    try {
        $session = stripe()->retrieveCheckoutSession($sessionId);
        $local = walletService()->findForStripeObject($session);
    } catch (StripeApiException $e) {
        $error = label('success.stripe_error', ['error' => $e->getMessage()]);
    }
}

render('success', [
    'sessionId' => $sessionId,
    'session'   => $session,
    'local'     => $local,
    'paid'      => $session !== null && WalletService::mapStatus($session) === Transaction::SUCCEEDED,
    'error'     => $error,
]);
