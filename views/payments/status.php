<?php
/**
 * @var \App\View\View                          $this
 * @var \App\Services\Dto\PaymentLookupResult   $result
 */

use App\Http\Paths;

$payment = $result->payment;
$transaction = $result->transaction;
?>
<h1 class="h3 mb-3">Consultar estado de una transacción</h1>

<form method="get" action="<?= $this->url(Paths::PAYMENT_STATUS) ?>" class="card shadow-sm mb-4">
    <div class="card-body">
        <label for="id" class="form-label">ID de la transacción</label>
        <div class="input-group">
            <input type="text" id="id" name="id" required value="<?= $this->e($result->query) ?>"
                   placeholder="pi_3Q… · cs_test_a1… · 15"
                   class="form-control font-monospace<?= $result->error !== null ? ' is-invalid' : '' ?>">
            <button type="submit" class="btn btn-primary">Consultar</button>
        </div>
        <div class="form-text">
            ID de un PaymentIntent (<code>pi_…</code>), de una sesión de Checkout (<code>cs_…</code>)
            o el número de la transacción en la app.
        </div>
    </div>
</form>

<?php if ($result->error !== null): ?>
    <div class="alert alert-danger"><?= $this->e($result->error) ?></div>
<?php endif; ?>

<?php if ($payment !== null): ?>
    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card shadow-sm h-100">
                <div class="card-header fw-semibold">Respuesta de Stripe</div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Tipo</dt>
                        <dd class="col-sm-8"><?= $this->e($payment->typeLabel()) ?></dd>

                        <dt class="col-sm-4">ID</dt>
                        <dd class="col-sm-8 text-break"><code><?= $this->e($payment->id) ?></code></dd>

                        <dt class="col-sm-4">Estado en Stripe</dt>
                        <dd class="col-sm-8">
                            <?= $this->stripeBadge($payment->stripeStatus) ?>
                            <?= $payment->paymentStatus !== null ? $this->stripeBadge($payment->paymentStatus) : '' ?>
                        </dd>

                        <dt class="col-sm-4">Estado equivalente</dt>
                        <dd class="col-sm-8"><?= $this->statusBadge($payment->mappedStatus) ?></dd>

                        <dt class="col-sm-4">Monto</dt>
                        <dd class="col-sm-8"><?= $this->e($payment->amount?->format() ?? '—') ?></dd>

                        <?php if ($payment->amountReceived !== null): ?>
                            <dt class="col-sm-4">Monto recibido</dt>
                            <dd class="col-sm-8"><?= $this->e($payment->amountReceived->format()) ?></dd>
                        <?php endif; ?>

                        <dt class="col-sm-4">Creada</dt>
                        <dd class="col-sm-8"><?= $this->date($payment->createdAt, 'Y-m-d H:i:s') ?></dd>

                        <?php if ($payment->expiresAt !== null): ?>
                            <dt class="col-sm-4">Expira</dt>
                            <dd class="col-sm-8"><?= $this->date($payment->expiresAt, 'Y-m-d H:i:s') ?></dd>
                        <?php endif; ?>

                        <?php if ($payment->customerEmail !== null): ?>
                            <dt class="col-sm-4">Cliente</dt>
                            <dd class="col-sm-8 text-break"><?= $this->e($payment->customerEmail) ?></dd>
                        <?php endif; ?>

                        <?php if ($payment->card !== null): ?>
                            <dt class="col-sm-4">Método de pago</dt>
                            <dd class="col-sm-8"><?= $this->e($payment->card->label()) ?></dd>
                        <?php endif; ?>

                        <?php if ($payment->paymentIntentId !== null): ?>
                            <dt class="col-sm-4">PaymentIntent</dt>
                            <dd class="col-sm-8 text-break">
                                <a href="<?= $this->url(Paths::PAYMENT_STATUS, ['id' => $payment->paymentIntentId]) ?>">
                                    <code><?= $this->e($payment->paymentIntentId) ?></code>
                                </a>
                            </dd>
                        <?php endif; ?>

                        <?php if ($payment->lastPaymentError !== null): ?>
                            <dt class="col-sm-4">Último error</dt>
                            <dd class="col-sm-8 text-danger"><?= $this->e($payment->lastPaymentError) ?></dd>
                        <?php endif; ?>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card shadow-sm h-100">
                <div class="card-header fw-semibold">Registro local</div>
                <div class="card-body">
                    <?php if ($transaction === null): ?>
                        <p class="text-body-secondary mb-0">
                            Esta transacción no fue creada desde la app, así que no afecta ninguna billetera.
                        </p>
                    <?php else: ?>
                        <dl class="row mb-0">
                            <dt class="col-5">Transacción</dt>
                            <dd class="col-7">#<?= $transaction->id ?></dd>
                            <dt class="col-5">Estado</dt>
                            <dd class="col-7"><?= $this->statusBadge($transaction->status) ?></dd>
                            <dt class="col-5">Monto</dt>
                            <dd class="col-7"><?= $this->e($transaction->amount->format()) ?></dd>
                            <?php if (!$transaction->refundedAmount->isZero()): ?>
                                <dt class="col-5">Reembolsado</dt>
                                <dd class="col-7"><?= $this->e($transaction->refundedAmount->format()) ?></dd>
                            <?php endif; ?>
                            <dt class="col-5">Abonado</dt>
                            <dd class="col-7">
                                <?= $transaction->creditedAt !== null ? 'Sí, ' . $this->date($transaction->creditedAt, 'Y-m-d H:i:s') : 'No' ?>
                            </dd>
                            <dt class="col-5">Actualizada</dt>
                            <dd class="col-7"><?= $this->date($transaction->updatedAt, 'Y-m-d H:i:s') ?></dd>
                        </dl>

                        <?php if ($result->canSync()): ?>
                            <div class="alert alert-warning small mt-3 mb-3">
                                El estado local no coincide con Stripe. Puede que el webhook no haya llegado todavía.
                            </div>
                            <form method="post" action="<?= $this->url(Paths::PAYMENT_SYNC) ?>">
                                <?= $this->csrfField() ?>
                                <input type="hidden" name="id" value="<?= $this->e($payment->id) ?>">
                                <button type="submit" class="btn btn-warning w-100">Sincronizar con Stripe</button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
