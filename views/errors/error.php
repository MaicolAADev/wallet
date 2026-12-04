<?php
/**
 * @var \App\View\View $this
 * @var int            $status
 * @var string         $message
 */

use App\Http\Paths;
?>
<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6 text-center">
        <h1 class="display-6"><?= $status ?></h1>
        <p class="lead"><?= $this->e($message) ?></p>
        <a href="<?= $this->url(Paths::HOME) ?>" class="btn btn-primary">Volver al inicio</a>
    </div>
</div>
