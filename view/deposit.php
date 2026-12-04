<?php
/**
 * Vista: formulario de depósito.
 *
 * @var array  $users
 * @var array  $errors    mensajes por campo (user_id, amount) y 'stripe'
 * @var array  $old       valores enviados, para no perderlos si hay error
 * @var string $currency
 * @var int    $minAmount en centavos
 */
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Depositar · Stripe Wallet</title>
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
                <li class="nav-item"><a class="nav-link active" aria-current="page" href="deposit.php">Depositar</a></li>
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

    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <h1 class="h3 mb-3">Depositar en una billetera</h1>

            <?php if (isset($errors['stripe'])): ?>
                <div class="alert alert-danger"><?= e($errors['stripe']) ?></div>
            <?php endif; ?>

            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <form method="post" action="deposit.php" novalidate>
                        <?= csrf_field() ?>

                        <div class="mb-3">
                            <label for="user_id" class="form-label">Usuario</label>
                            <select id="user_id" name="user_id" required
                                    class="form-select <?= isset($errors['user_id']) ? 'is-invalid' : '' ?>">
                                <option value="">Selecciona…</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?= (int) $u['id'] ?>" <?= $old['user_id'] === (int) $u['id'] ? 'selected' : '' ?>>
                                        <?= e($u['name']) ?> — saldo <?= e(money((int) $u['balance'], $u['currency'])) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback"><?= e($errors['user_id'] ?? '') ?></div>
                        </div>

                        <div class="mb-4">
                            <label for="amount" class="form-label">Monto</label>
                            <div class="input-group has-validation">
                                <span class="input-group-text">$</span>
                                <input type="text" inputmode="decimal" id="amount" name="amount" required
                                       placeholder="25.00" value="<?= e($old['amount']) ?>"
                                       class="form-control <?= isset($errors['amount']) ? 'is-invalid' : '' ?>">
                                <span class="input-group-text"><?= e(strtoupper($currency)) ?></span>
                                <div class="invalid-feedback"><?= e($errors['amount'] ?? '') ?></div>
                            </div>
                            <div class="form-text">
                                Mínimo <?= e(money($minAmount, $currency)) ?>. Serás redirigido a la página de pago de Stripe.
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Ir a pagar</button>
                    </form>
                </div>
            </div>

            <div class="alert alert-info mt-4 small mb-0">
                <strong>Modo de prueba.</strong> Usa la tarjeta <code>4242 4242 4242 4242</code> (pago exitoso)
                o <code>4000 0000 0000 0002</code> (rechazada), con cualquier fecha futura y cualquier CVC.
            </div>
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
