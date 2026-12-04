<?php
/**
 * Consulta del estado de una transacción en la API de Stripe.
 *
 * Acepta:
 *   - pi_...            ID de un PaymentIntent
 *   - cs_test_... / cs_live_...  ID de una sesión de Checkout
 *   - 123               ID local de la transacción (se busca su ID de Stripe)
 *
 * Si Stripe reporta un estado distinto al guardado localmente (por ejemplo,
 * porque el webhook no llegó), el botón "Sincronizar" aplica el estado de
 * Stripe con la misma lógica idempotente que usa el webhook.
 */
require __DIR__ . '/../src/bootstrap.php';

const STRIPE_ID_PATTERN = '/^(pi|cs_test|cs_live)_[A-Za-z0-9]+$/';

/** Trae el objeto de Stripe según el prefijo del ID. */
function fetch_from_stripe(string $id): array
{
    return str_starts_with($id, 'pi_')
        ? stripe()->retrievePaymentIntent($id)
        : stripe()->retrieveCheckoutSession($id);
}

$id = trim((string) ($_GET['id'] ?? $_POST['id'] ?? ''));

// ---------------------------------------------------------------------
// POST: sincronizar el estado local con el de Stripe
// ---------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (preg_match(STRIPE_ID_PATTERN, $id)) {
        try {
            $tx = wallet()->syncFromStripe(fetch_from_stripe($id));
            if ($tx === null) {
                flash('warning', 'Esta transacción de Stripe no corresponde a ningún depósito de la app.');
            } else {
                flash('success', "Transacción #{$tx['id']} sincronizada. Estado actual: {$tx['status']}"
                    . ($tx['credited_at'] ? ' (abonada a la billetera).' : '.'));
            }
        } catch (StripeApiException $e) {
            flash('danger', 'Stripe respondió con un error: ' . $e->getMessage());
        }
    }
    redirect('status.php?id=' . urlencode($id));
}

// ---------------------------------------------------------------------
// GET: consultar
// ---------------------------------------------------------------------
$error = null;
$object = null;   // respuesta de Stripe
$local = null;    // transacción en nuestra BD
$stripeId = $id;

if ($id !== '') {
    // ID local: buscamos el ID de Stripe asociado.
    if (ctype_digit($id)) {
        $local = repo()->findTransaction((int) $id);
        $stripeId = $local['stripe_payment_intent_id'] ?? $local['stripe_session_id'] ?? '';
        if ($local === null) {
            $error = "No existe la transacción #{$id}.";
        } elseif ($stripeId === '') {
            $error = "La transacción #{$id} no tiene ID de Stripe: la sesión de pago no se llegó a crear.";
        }
    } elseif (!preg_match(STRIPE_ID_PATTERN, $id)) {
        $error = 'El ID no tiene un formato válido. Debe empezar por pi_, cs_test_ o cs_live_, o ser un número de transacción.';
    }

    if ($error === null) {
        try {
            $object = fetch_from_stripe($stripeId);
            $local ??= wallet()->findForStripeObject($object);
        } catch (StripeApiException $e) {
            $error = $e->getCode() === 404
                ? 'Stripe no encontró ninguna transacción con ese ID.'
                : 'Stripe respondió con un error: ' . $e->getMessage();
        }
    }
}

$mapped = $object !== null ? WalletService::mapStatus($object) : null;

render('status', [
    'id'       => $id,
    'stripeId' => $stripeId,
    'object'   => $object,
    'local'    => $local,
    'mapped'   => $mapped,
    // El botón aparece si el pago existe en ambos lados y los estados no coinciden.
    'canSync'  => $object !== null && $local !== null
        && $local['status'] !== 'succeeded' && $local['status'] !== $mapped,
    'error'    => $error,
]);
