<?php
/**
 * Vista: resultado al volver de Stripe Checkout.
 *
 * @var string      $sessionId
 * @var array|null  $session   sesión de Checkout consultada en Stripe
 * @var Transaction|null $local transacción local
 * @var bool        $paid
 * @var string|null $error
 */

declare(strict_types=1);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Resultado del pago · Stripe Wallet</title>
    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
          crossorigin="anonymous">
</head>
<body class="bg-body-tertiary">
<nav class="navbar navbar-expand-md navbar-dark bg-dark mb-4">
    <div class="container">
        <a class="navbar-brand fw-semibold" href="index.php">Stripe Wallet</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
                aria-controls="mainNav" aria-expanded="false" aria-label="Abrir menú">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav ms-auto">
                <li class="nav-item"><a class="nav-link" href="index.php">Billeteras</a></li>
                <li class="nav-item"><a class="nav-link" href="deposit.php">Depositar</a></li>
                <li class="nav-item"><a class="nav-link" href="status.php">Consultar estado</a></li>
            </ul>
        </div>
    </div>
</nav>

<main class="container pb-5">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <?php if ($error): ?>
                <div class="alert alert-danger"><?= e($error) ?></div>
            <?php else: ?>
                <div class="card shadow-sm text-center">
                    <div class="card-body p-4">
                        <?php if ($paid): ?>
                            <h1 class="h3 text-success">¡Pago recibido!</h1>
                            <p class="mb-1">Stripe confirmó el pago de
                                <strong><?= e(money($session['amount_total'], $session['currency'])) ?></strong>.</p>
                        <?php else: ?>
                            <h1 class="h3 text-warning">Pago en proceso</h1>
                            <p class="mb-1">Stripe aún no confirma el pago (estado: <?= e($session['payment_status']) ?>).</p>
                        <?php endif; ?>

                        <?php if ($local): ?>
                            <p class="text-body-secondary small mt-3">
                                Transacción #<?= $local->id ?> ·
                                estado local <?= status_badge($local->status) ?> ·
                                <?= $local->isCredited() ? 'ya abonada a la billetera' : 'el saldo se actualizará cuando llegue la confirmación de Stripe (webhook)' ?>
                            </p>
                        <?php endif; ?>

                        <div class="d-flex gap-2 justify-content-center mt-4">
                            <a href="index.php" class="btn btn-primary">Ver billeteras</a>
                            <a href="status.php?id=<?= e(urlencode($sessionId)) ?>" class="btn btn-outline-secondary">Ver detalle en Stripe</a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<footer class="container text-center text-body-secondary small pb-4">
    Integración de prueba con Stripe (modo test) · PHP <?= e(PHP_VERSION) ?>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz"
        crossorigin="anonymous"></script>
</body>
</html>
