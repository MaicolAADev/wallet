<?php

declare(strict_types=1);

namespace App\Enums;

/** Tipo de mensaje flash; el valor es la clase de alerta de Bootstrap. */
enum FlashType: string
{
    case SUCCESS = 'success';
    case INFO = 'info';
    case WARNING = 'warning';
    case DANGER = 'danger';
}
