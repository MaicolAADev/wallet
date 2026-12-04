<?php
/**
 * @var \App\View\View                          $this
 * @var list<\App\Models\Wallet>                $wallets
 * @var list<\App\Services\Dto\DepositLimits>   $limits    uno por moneda
 * @var int|null                                $selectedUserId
 * @var string                                  $amount    lo que escribió el usuario
 * @var array<string, string>                   $errors    campo => mensaje
 * @var string                                  $formToken
 */

use App\Http\Paths;
use App\Services\DepositService;

$fieldClass = fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
?>
<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">
        <h1 class="h3 mb-3">Depositar en una billetera</h1>

        <?php foreach (['stripe', DepositService::FIELD_FORM] as $generalError): ?>
            <?php if (isset($errors[$generalError])): ?>
                <div class="alert alert-danger"><?= $this->e($errors[$generalError]) ?></div>
            <?php endif; ?>
        <?php endforeach; ?>

        <div class="card shadow-sm">
            <div class="card-body p-4">
                <form method="post" action="<?= $this->url(Paths::DEPOSIT_STORE) ?>" novalidate>
                    <?= $this->csrfField() ?>
                    <input type="hidden" name="form_token" value="<?= $this->e($formToken) ?>">

                    <div class="mb-3">
                        <label for="user_id" class="form-label">Usuario</label>
                        <select id="user_id" name="<?= DepositService::FIELD_USER ?>" required
                                class="form-select<?= $fieldClass(DepositService::FIELD_USER) ?>">
                            <option value="">Selecciona…</option>
                            <?php foreach ($wallets as $wallet): ?>
                                <option value="<?= $wallet->owner->id ?>" <?= $selectedUserId === $wallet->owner->id ? 'selected' : '' ?>>
                                    <?= $this->e($wallet->owner->name) ?> — saldo <?= $this->e($wallet->balance->format()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback"><?= $this->e($errors[DepositService::FIELD_USER] ?? '') ?></div>
                    </div>

                    <div class="mb-4">
                        <label for="amount" class="form-label">Monto</label>
                        <input type="text" inputmode="decimal" id="amount" name="<?= DepositService::FIELD_AMOUNT ?>" required
                               placeholder="25.00" value="<?= $this->e($amount) ?>"
                               class="form-control<?= $fieldClass(DepositService::FIELD_AMOUNT) ?>">
                        <div class="invalid-feedback"><?= $this->e($errors[DepositService::FIELD_AMOUNT] ?? '') ?></div>
                        <div class="form-text">
                            En la moneda de la billetera.
                            <?php foreach ($limits as $limit): ?>
                                <?= $this->e($limit->currency->code()) ?>:
                                de <?= $this->e($limit->minimum->format()) ?> a <?= $this->e($limit->maximum->format()) ?>.
                            <?php endforeach; ?>
                            Serás redirigido a la página de pago de Stripe.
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
