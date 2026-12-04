<?php

declare(strict_types=1);

namespace App\Http;

final class BasicCredentials
{
    public function __construct(
        public readonly string $username,
        public readonly string $password,
    ) {
    }
}
