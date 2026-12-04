<?php

declare(strict_types=1);

namespace App\Support;

use Throwable;

/** Escribe en el log de PHP (error_log). */
final class ErrorLogLogger implements Logger
{
    public function info(string $message): void
    {
        error_log('[INFO] ' . $message);
    }

    public function warning(string $message): void
    {
        error_log('[WARNING] ' . $message);
    }

    public function error(string $message, ?Throwable $exception = null): void
    {
        error_log('[ERROR] ' . $message . ($exception === null ? '' : PHP_EOL . $exception));
    }
}
