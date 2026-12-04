<?php

declare(strict_types=1);

namespace App\Config;

/** Credenciales del panel (HTTP Basic). */
final class AdminConfig
{
    public function __construct(
        public readonly string $username,
        public readonly string $password,
    ) {
    }
}
