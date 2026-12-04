<?php
/**
 * @var \App\View\View                         $this
 * @var list<\App\Models\Wallet>               $wallets
 * @var list<\App\Models\TransactionSummary>   $transactions
 */

use App\Http\Paths;
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">Billeteras</h1>
    <a href="<?= $this->url(Paths::DEPOSIT_FORM) ?>" class="btn btn-primary">Nuevo depósito</a>
</div>

<div class="row g-3 mb-5">
    <?php foreach ($wallets as $wallet): ?>
        <div class="col-sm-6 col-lg-4">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <h2 class="h6 card-title mb-1"><?= $this->e($wallet->owner->name) ?></h2>
                    <p class="text-body-secondary small mb-3"><?= $this->e($wallet->owner->email) ?></p>
                    <p class="fs-3 fw-semibold mb-0"><?= $this->e($wallet->balance->format()) ?></p>
                </div>
                <div class="card-footer bg-transparent">
                    <a href="<?= $this->url(Paths::DEPOSIT_FORM, ['user_id' => $wallet->owner->id]) ?>"
                       class="btn btn-sm btn-outline-primary">Depositar</a>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<h2 class="h5 mb-3">Últimas transacciones</h2>

<?php if ($transactions === []): ?>
    <div class="alert alert-light border">
        Todavía no hay depósitos. <a href="<?= $this->url(Paths::DEPOSIT_FORM) ?>">Crea el primero</a>.
    </div>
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
            <?php foreach ($transactions as $item): ?>
                <?php $transaction = $item->transaction; ?>
                <tr>
                    <td><?= $transaction->id ?></td>
                    <td><?= $this->e($item->userName) ?></td>
                    <td class="text-end">
                        <?= $this->e($transaction->amount->format()) ?>
                        <?php if ($transaction->isPartiallyRefunded()): ?>
                            <div class="small text-body-secondary">Reembolsado <?= $this->e($transaction->refundedAmount->format()) ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?= $this->statusBadge($transaction->status) ?>
                        <?php if ($transaction->failureMessage !== null): ?>
                            <div class="small text-danger"><?= $this->e($transaction->failureMessage) ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?= $transaction->isCredited() ? 'Sí' : 'No' ?></td>
                    <td class="small"><?= $this->date($transaction->createdAt) ?></td>
                    <td class="small">
                        <?php if ($transaction->stripeReference() !== null): ?>
                            <a href="<?= $this->url(Paths::PAYMENT_STATUS, ['id' => $transaction->id]) ?>"
                               class="font-monospace text-break"><?= $this->e($transaction->stripeReference()) ?></a>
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
