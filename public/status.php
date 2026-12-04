<?php
/**
 * Consulta el estado de una transacción en Stripe por su ID (pi_..., cs_...)
 * o por el número local. El POST sincroniza el estado local con el de Stripe.
 */

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$id = input_string('id');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (StripeClient::isValidId($id)) {
        try {
            $tx = walletService()->syncById($id);
            if ($tx === null) {
                flash('warning', label('lookup.foreign'));
            } else {
                flash('success', label($tx->isCredited() ? 'lookup.synced_credited' : 'lookup.synced', [
                    'id'     => $tx->id,
                    'status' => label("status.{$tx->status}"),
                ]));
            }
        } catch (StripeApiException $e) {
            flash('danger', label('lookup.stripe_error', ['error' => $e->getMessage()]));
        }
    }
    redirect('status.php?id=' . urlencode($id));
}

$error = null;
$object = null;
$local = null;
$mapped = null;
$stripeId = $id;

if ($id !== '') {
    try {
        $stripeId = walletService()->resolveStripeId($id);
        $object = stripe()->retrieve($stripeId);
        $local = walletService()->findForStripeObject($object);
        $mapped = WalletService::mapStatus($object);
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (StripeApiException $e) {
        $error = $e->getCode() === 404
            ? label('lookup.stripe_not_found')
            : label('lookup.stripe_error', ['error' => $e->getMessage()]);
    }
}

render('status', [
    'id'       => $id,
    'stripeId' => $stripeId,
    'object'   => $object,
    'local'    => $local,
    'mapped'   => $mapped,
    'canSync'  => $local !== null && $mapped !== null && $local->needsSync($mapped),
    'error'    => $error,
]);
