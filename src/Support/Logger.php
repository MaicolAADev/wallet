<?php

declare(strict_types=1);

namespace App\Support;

use Throwable;

interface Logger
{
    public function info(string $message): void;

    public function warning(string $message): void;

    public function error(string $message, ?Throwable $exception = null): void;
}
