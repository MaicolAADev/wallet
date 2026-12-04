<?php
/**
 * Vista: saldos y últimas transacciones.
 *
 * @var array $users
 * @var array $transactions
 */
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Billeteras · Stripe Wallet</title>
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
                <li class="nav-item"><a class="nav-link active" aria-current="page" href="index.php">Billeteras</a></li>
                <li class="nav-item"><a class="nav-link" href="deposit.php">Depositar</a></li>
                <li class="nav-item"><a class="nav-link" href="status.php">Consultar estado</a></li>
            </ul>
        </div>
    </div>
</nav>

<main class="container pb-5">
    <?php foreach (pull_flash() as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
            <?= e($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    <?php endforeach; ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 mb-0">Billeteras</h1>
        <a href="deposit.php" class="btn btn-primary">Nuevo depósito</a>
    </div>

    <div class="row g-3 mb-5">
        <?php foreach ($users as $user): ?>
            <div class="col-sm-6 col-lg-4">
                <div class="card shadow-sm h-100">
                    <div class="card-body">
                        <h2 class="h6 card-title mb-1"><?= e($user['name']) ?></h2>
                        <p class="text-body-secondary small mb-3"><?= e($user['email']) ?></p>
                        <p class="fs-3 fw-semibold mb-0"><?= e(money((int) $user['balance'], $user['currency'])) ?></p>
                    </div>
                    <div class="card-footer bg-transparent">
                        <a href="deposit.php?user_id=<?= (int) $user['id'] ?>" class="btn btn-sm btn-outline-primary">Depositar</a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <h2 class="h5 mb-3">Últimas transacciones</h2>

    <?php if (!$transactions): ?>
        <div class="alert alert-light border">Todavía no hay depósitos. <a href="deposit.php">Crea el primero</a>.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle bg-white shadow-sm">
                <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Usuario</th>
                    <th class="text-end">Monto</th>
                    <th>Estado</th>
                    <th>Abonado</th>
                    <th>Creada</th>
                    <th>ID en Stripe</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($transactions as $tx): ?>
                    <?php $stripeId = $tx['stripe_payment_intent_id'] ?? $tx['stripe_session_id']; ?>
                    <tr>
                        <td><?= (int) $tx['id'] ?></td>
                        <td><?= e($tx['user_name']) ?></td>
                        <td class="text-end"><?= e(money((int) $tx['amount'], $tx['currency'])) ?></td>
                        <td>
                            <?= status_badge($tx['status']) ?>
                            <?php if ($tx['failure_message']): ?>
                                <div class="small text-danger"><?= e($tx['failure_message']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= $tx['credited_at'] ? 'Sí' : 'No' ?></td>
                        <td class="small"><?= e(date('Y-m-d H:i', strtotime($tx['created_at']))) ?></td>
                        <td class="small">
                            <?php if ($stripeId): ?>
                                <a href="status.php?id=<?= e(urlencode($stripeId)) ?>" class="font-monospace text-break"><?= e($stripeId) ?></a>
                            <?php else: ?>
                                <span class="text-body-secondary">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>

<footer class="container text-center text-body-secondary small pb-4">
    Integración de prueba con Stripe (modo test) · PHP <?= e(PHP_VERSION) ?>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz"
        crossorigin="anonymous"></script>
</body>
</html>
