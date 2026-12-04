<?php
/**
 * Inicio: saldo de cada billetera y últimas transacciones.
 */
require __DIR__ . '/../src/bootstrap.php';

render('index', [
    'users'        => repo()->users(),
    'transactions' => repo()->latestTransactions(),
]);
