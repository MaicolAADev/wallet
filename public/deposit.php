<?php
/**
 * Depósito a billetera.
 *
 * GET:  muestra el formulario (usuario + monto).
 * POST: registra la transacción como "pending", crea una sesión de Stripe
 *       Checkout y redirige al usuario a la página de pago de Stripe.
 *
 * El saldo NO se suma aquí ni en success.php: se suma cuando llega el
 * webhook que confirma el pago (o al sincronizar desde status.php).
 */
require __DIR__ . '/../src/bootstrap.php';

const MIN_AMOUNT = 50;        // 0.50 USD: mínimo que acepta Stripe
const MAX_AMOUNT = 1_000_000; // 10,000.00 USD: límite de la app

$currency = env('APP_CURRENCY', 'usd');
$users = repo()->users();
$errors = [];
$old = [
    'user_id' => (int) ($_GET['user_id'] ?? 0),
    'amount'  => '',
];

// El usuario volvió desde Stripe pulsando "atrás" en la página de pago.
if (isset($_GET['canceled'])) {
    flash('warning', 'Cancelaste el pago. La transacción #' . (int) $_GET['canceled'] . ' queda pendiente hasta que la sesión de Stripe expire.');
    redirect('deposit.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $old['user_id'] = (int) ($_POST['user_id'] ?? 0);
    $old['amount'] = trim((string) ($_POST['amount'] ?? ''));

    $user = repo()->findUser($old['user_id']);
    if ($user === null) {
        $errors['user_id'] = 'Selecciona un usuario válido.';
    }

    // Se convierte "12.5" a 1250 centavos trabajando con el texto, sin floats.
    $amountText = str_replace(',', '.', $old['amount']);
    if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $amountText)) {
        $errors['amount'] = 'Ingresa un monto válido, con máximo dos decimales.';
    } else {
        [$whole, $decimals] = array_pad(explode('.', $amountText), 2, '');
        $amount = (int) $whole * 100 + (int) str_pad($decimals, 2, '0');

        if ($amount < MIN_AMOUNT || $amount > MAX_AMOUNT) {
            $errors['amount'] = 'El monto debe estar entre ' . money(MIN_AMOUNT, $currency) . ' y ' . money(MAX_AMOUNT, $currency) . '.';
        }
    }

    if (!$errors) {
        $transactionId = repo()->createTransaction((int) $user['id'], $amount, $currency);

        try {
            $session = stripe()->createCheckoutSession([
                'mode'                => 'payment',
                'client_reference_id' => (string) $transactionId,
                'customer_email'      => $user['email'],
                'line_items'          => [[
                    'quantity'   => 1,
                    'price_data' => [
                        'currency'     => $currency,
                        'unit_amount'  => $amount,
                        'product_data' => [
                            'name'        => 'Recarga de billetera',
                            'description' => 'Depósito #' . $transactionId . ' para ' . $user['name'],
                        ],
                    ],
                ]],
                // La metadata viaja en los webhooks y permite ubicar la transacción local.
                // Se repite en el PaymentIntent porque sus eventos no traen la de la sesión.
                'metadata'            => ['transaction_id' => $transactionId, 'user_id' => $user['id']],
                'payment_intent_data' => [
                    'metadata' => ['transaction_id' => $transactionId, 'user_id' => $user['id']],
                ],
                // Stripe reemplaza {CHECKOUT_SESSION_ID} por el ID real de la sesión.
                'success_url'         => app_url('success.php') . '?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url'          => app_url('deposit.php') . '?canceled=' . $transactionId,
            ], 'deposit-' . $transactionId);

            repo()->attachCheckoutSession($transactionId, $session['id']);

            // 303: el navegador va a la página de pago de Stripe con un GET.
            header('Location: ' . $session['url'], true, 303);
            exit;
        } catch (StripeApiException $e) {
            repo()->markTransactionFailed($transactionId, $e->getMessage());
            $errors['stripe'] = 'Stripe no pudo crear la sesión de pago: ' . $e->getMessage();
        }
    }
}

render('deposit', [
    'users'     => $users,
    'errors'    => $errors,
    'old'       => $old,
    'currency'  => $currency,
    'minAmount' => MIN_AMOUNT,
]);
