<?php

declare(strict_types=1);

namespace App\Http;

use App\Enums\FlashType;

/** Mensaje que se muestra una vez en la siguiente página. */
final class FlashMessage
{
    public function __construct(
        public readonly FlashType $type,
        public readonly string $message,
    ) {
    }
}
