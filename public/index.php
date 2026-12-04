<?php
/**
 * Inicio: saldo de cada billetera y últimas transacciones.
 */

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

render('index', [
    'users'        => userRepository()->all(),
    'transactions' => transactionRepository()->latest(LATEST_TRANSACTIONS_LIMIT),
]);
