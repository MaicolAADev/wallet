<?php
/**
 * Formulario de depósito. El POST crea el pago en Stripe Checkout y redirige
 * a la página de pago. El saldo se abona cuando llega el webhook.
 */

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

/**
 * Convierte el monto escrito a centavos sin usar floats: "12.5" -> 1250.
 *
 * @param string $text Monto escrito por el usuario; acepta punto o coma.
 * @return int|null Centavos, o null si el formato no es válido.
 */
function parse_amount(string $text): ?int
{
    $text = str_replace(',', '.', $text);
    if (!preg_match(DEPOSIT_AMOUNT_PATTERN, $text)) {
        return null;
    }
    [$whole, $decimals] = array_pad(explode('.', $text), 2, '');
    $cents = ltrim($whole . str_pad($decimals, 2, '0'), '0');
    $value = filter_var($cents === '' ? '0' : $cents, FILTER_VALIDATE_INT);
    return $value === false ? null : $value;
}

$currency = Config::currency();
$errors = [];
$old = [
    'user_id' => input_int('user_id'),
    'amount'  => input_string('amount'),
];

$canceledId = input_int('canceled');
if ($canceledId !== null) {
    flash('warning', label('deposit.canceled', ['id' => $canceledId]));
    redirect('deposit.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $user = $old['user_id'] !== null ? userRepository()->find($old['user_id']) : null;
    if ($user === null) {
        $errors['user_id'] = label('deposit.invalid_user');
    } else {
        $currency = $user->currency;
    }

    $amount = parse_amount($old['amount']);
    if ($amount === null) {
        $errors['amount'] = label('deposit.invalid_amount');
    } elseif ($amount < MIN_DEPOSIT_AMOUNT || $amount > MAX_DEPOSIT_AMOUNT) {
        $errors['amount'] = label('deposit.amount_range', [
            'min' => money(MIN_DEPOSIT_AMOUNT, $currency),
            'max' => money(MAX_DEPOSIT_AMOUNT, $currency),
        ]);
    }

    if (!$errors) {
        try {
            redirect(walletService()->startDeposit($user, $amount));
        } catch (StripeApiException $e) {
            $errors['stripe'] = label('deposit.stripe_error', ['error' => $e->getMessage()]);
        }
    }
}

render('deposit', [
    'users'     => userRepository()->all(),
    'errors'    => $errors,
    'old'       => $old,
    'currency'  => $currency,
    'minAmount' => MIN_DEPOSIT_AMOUNT,
]);
