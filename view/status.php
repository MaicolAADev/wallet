<?php
/**
 * Vista: consulta del estado de una transacción.
 *
 * @var string      $id        lo que escribió el usuario
 * @var string      $stripeId  ID de Stripe consultado (pi_... o cs_...)
 * @var array|null  $object    respuesta de Stripe (checkout.session o payment_intent)
 * @var array|null  $local     transacción local
 * @var string|null $mapped    estado interno equivalente al de Stripe
 * @var bool        $canSync   mostrar el botón "Sincronizar"
 * @var string|null $error
 */

// Una sesión y un PaymentIntent traen los datos en campos distintos;
// aquí se sacan los que se van a mostrar.
if ($object !== null) {
    $isSession = $object['object'] === 'checkout.session';
    $pi = $isSession ? ($object['payment_intent'] ?? null) : $object;
    $pi = is_array($pi) ? $pi : null;
    $charge = is_array($pi['latest_charge'] ?? null) ? $pi['latest_charge'] : null;
    $card = $charge['payment_method_details']['card'] ?? null;
    $email = $object['customer_details']['email'] ?? $charge['billing_details']['email'] ?? null;
    $amount = $isSession ? $object['amount_total'] : $object['amount'];
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Consultar estado · Stripe Wallet</title>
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
                <li class="nav-item"><a class="nav-link active" aria-current="page" href="status.php">Consultar estado</a></li>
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

    <h1 class="h3 mb-3">Consultar estado de una transacción</h1>

    <form method="get" action="status.php" class="card shadow-sm mb-4">
        <div class="card-body">
            <label for="id" class="form-label">ID de la transacción</label>
            <div class="input-group">
                <input type="text" id="id" name="id" required value="<?= e($id) ?>"
                       placeholder="pi_3Q… · cs_test_a1… · 15"
                       class="form-control font-monospace <?= $error ? 'is-invalid' : '' ?>">
                <button type="submit" class="btn btn-primary">Consultar</button>
            </div>
            <div class="form-text">
                ID de un PaymentIntent (<code>pi_…</code>), de una sesión de Checkout (<code>cs_…</code>) o el número de la transacción en la app.
            </div>
        </div>
    </form>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($object !== null): ?>
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card shadow-sm h-100">
                    <div class="card-header fw-semibold">Respuesta de Stripe</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-4">Tipo</dt>
                            <dd class="col-sm-8"><?= $isSession ? 'Checkout Session' : 'PaymentIntent' ?></dd>

                            <dt class="col-sm-4">ID</dt>
                            <dd class="col-sm-8 text-break"><code><?= e($object['id']) ?></code></dd>

                            <dt class="col-sm-4">Estado en Stripe</dt>
                            <dd class="col-sm-8">
                                <?= status_badge($object['status']) ?>
                                <?= $isSession ? status_badge($object['payment_status']) : '' ?>
                            </dd>

                            <dt class="col-sm-4">Estado equivalente</dt>
                            <dd class="col-sm-8"><?= status_badge($mapped) ?></dd>

                            <dt class="col-sm-4">Monto</dt>
                            <dd class="col-sm-8"><?= e(money((int) $amount, $object['currency'])) ?></dd>

                            <?php if ($pi !== null): ?>
                                <dt class="col-sm-4">Monto recibido</dt>
                                <dd class="col-sm-8"><?= e(money((int) $pi['amount_received'], $pi['currency'])) ?></dd>
                            <?php endif; ?>

                            <dt class="col-sm-4">Creada</dt>
                            <dd class="col-sm-8"><?= e(date('Y-m-d H:i:s', $object['created'])) ?></dd>

                            <?php if ($isSession && $object['status'] === 'open'): ?>
                                <dt class="col-sm-4">Expira</dt>
                                <dd class="col-sm-8"><?= e(date('Y-m-d H:i:s', $object['expires_at'])) ?></dd>
                            <?php endif; ?>

                            <?php if ($email): ?>
                                <dt class="col-sm-4">Cliente</dt>
                                <dd class="col-sm-8 text-break"><?= e($email) ?></dd>
                            <?php endif; ?>

                            <?php if ($card): ?>
                                <dt class="col-sm-4">Método de pago</dt>
                                <dd class="col-sm-8"><?= e(ucfirst($card['brand']) . ' •••• ' . $card['last4']) ?></dd>
                            <?php endif; ?>

                            <?php if ($isSession && $pi !== null): ?>
                                <dt class="col-sm-4">PaymentIntent</dt>
                                <dd class="col-sm-8 text-break">
                                    <a href="status.php?id=<?= e(urlencode($pi['id'])) ?>"><code><?= e($pi['id']) ?></code></a>
                                </dd>
                            <?php endif; ?>

                            <?php if (!empty($pi['last_payment_error']['message'])): ?>
                                <dt class="col-sm-4">Último error</dt>
                                <dd class="col-sm-8 text-danger"><?= e($pi['last_payment_error']['message']) ?></dd>
                            <?php endif; ?>
                        </dl>
                    </div>
                    <div class="card-footer bg-transparent">
                        <a class="small" data-bs-toggle="collapse" href="#rawJson" role="button" aria-expanded="false" aria-controls="rawJson">
                            Ver JSON completo
                        </a>
                        <pre id="rawJson" class="collapse small bg-light border rounded p-3 mt-2 mb-0" style="max-height: 400px"><?=
                            e(json_encode($object, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></pre>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card shadow-sm h-100">
                    <div class="card-header fw-semibold">Registro local</div>
                    <div class="card-body">
                        <?php if ($local === null): ?>
                            <p class="text-body-secondary mb-0">Esta transacción no fue creada desde la app, así que no afecta ninguna billetera.</p>
                        <?php else: ?>
                            <dl class="row mb-0">
                                <dt class="col-5">Transacción</dt>
                                <dd class="col-7">#<?= (int) $local['id'] ?></dd>
                                <dt class="col-5">Estado</dt>
                                <dd class="col-7"><?= status_badge($local['status']) ?></dd>
                                <dt class="col-5">Monto</dt>
                                <dd class="col-7"><?= e(money((int) $local['amount'], $local['currency'])) ?></dd>
                                <dt class="col-5">Abonado</dt>
                                <dd class="col-7">
                                    <?= $local['credited_at'] ? 'Sí, ' . e(date('Y-m-d H:i:s', strtotime($local['credited_at']))) : 'No' ?>
                                </dd>
                                <dt class="col-5">Actualizada</dt>
                                <dd class="col-7"><?= e(date('Y-m-d H:i:s', strtotime($local['updated_at']))) ?></dd>
                            </dl>

                            <?php if ($canSync): ?>
                                <div class="alert alert-warning small mt-3 mb-3">
                                    El estado local no coincide con Stripe. Puede que el webhook no haya llegado todavía.
                                </div>
                                <form method="post" action="status.php">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= e($stripeId) ?>">
                                    <button type="submit" class="btn btn-warning w-100">Sincronizar con Stripe</button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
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
