<?php
/**
 * @var \App\View\View                                 $this
 * @var \App\Services\Dto\DepositConfirmation|null     $confirmation
 * @var string|null                                    $error
 */

use App\Http\Paths;
?>
<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">
        <?php if ($confirmation === null): ?>
            <div class="alert alert-danger"><?= $this->e($error) ?></div>
            <a href="<?= $this->url(Paths::HOME) ?>" class="btn btn-primary">Ver billeteras</a>
        <?php else: ?>
            <?php $session = $confirmation->session; $transaction = $confirmation->transaction; ?>
            <div class="card shadow-sm text-center">
                <div class="card-body p-4">
                    <?php if ($confirmation->isPaid()): ?>
                        <h1 class="h3 text-success">¡Pago recibido!</h1>
                        <p class="mb-1">Stripe confirmó el pago de
                            <strong><?= $this->e($session->totalAmount()?->format() ?? '—') ?></strong>.</p>
                    <?php else: ?>
                        <h1 class="h3 text-warning">Pago en proceso</h1>
                        <p class="mb-1">Stripe aún no confirma el pago (estado: <?= $this->stripeBadge($session->paymentStatus) ?>).</p>
                    <?php endif; ?>

                    <?php if ($transaction !== null): ?>
                        <p class="text-body-secondary small mt-3">
                            Transacción #<?= $transaction->id ?> ·
                            estado local <?= $this->statusBadge($transaction->status) ?> ·
                            <?= $transaction->isCredited()
                                ? 'ya abonada a la billetera'
                                : 'el saldo se actualizará cuando Stripe confirme el pago' ?>
                        </p>
                    <?php endif; ?>

                    <div class="d-flex gap-2 justify-content-center mt-4">
                        <a href="<?= $this->url(Paths::HOME) ?>" class="btn btn-primary">Ver billeteras</a>
                        <a href="<?= $this->url(Paths::PAYMENT_STATUS, ['id' => $session->id]) ?>"
                           class="btn btn-outline-secondary">Ver detalle en Stripe</a>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
