<?php
/**
 * Layout común de todas las páginas.
 *
 * @var \App\View\View                $this
 * @var string                        $title
 * @var string                        $activeNav
 * @var string                        $content   HTML ya renderizado de la página
 * @var list<\App\Http\FlashMessage>  $flashes
 */

use App\Config\Constants;
use App\Http\Paths;

$menu = [
    Paths::HOME => 'Billeteras',
    Paths::DEPOSIT_FORM => 'Depositar',
    Paths::PAYMENT_STATUS => 'Consultar estado',
];
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $this->e($title) ?> · <?= $this->e(Constants::APP_NAME) ?></title>
    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
          crossorigin="anonymous">
</head>
<body class="bg-body-tertiary">
<nav class="navbar navbar-expand-md navbar-dark bg-dark mb-4">
    <div class="container">
        <a class="navbar-brand fw-semibold" href="<?= $this->url(Paths::HOME) ?>"><?= $this->e(Constants::APP_NAME) ?></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
                aria-controls="mainNav" aria-expanded="false" aria-label="Abrir menú">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav ms-auto">
                <?php foreach ($menu as $path => $label): ?>
                    <li class="nav-item">
                        <a class="nav-link<?= $path === $activeNav ? ' active' : '' ?>"
                           <?= $path === $activeNav ? 'aria-current="page"' : '' ?>
                           href="<?= $this->url($path) ?>"><?= $this->e($label) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</nav>

<main class="container pb-5">
    <?php foreach ($flashes as $flash): ?>
        <div class="alert alert-<?= $this->e($flash->type->value) ?> alert-dismissible fade show" role="alert">
            <?= $this->e($flash->message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    <?php endforeach; ?>

    <?= $content ?>
</main>

<footer class="container text-center text-body-secondary small pb-4">
    Integración de prueba con Stripe (modo test)
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz"
        crossorigin="anonymous"></script>
</body>
</html>
