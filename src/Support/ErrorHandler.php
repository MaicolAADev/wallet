<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\ConfigurationException;
use ErrorException;
use Throwable;

/**
 * Configura el manejo de errores de PHP: los warnings y notices se vuelven
 * excepciones y nunca se imprimen en pantalla (el detalle va al log).
 */
final class ErrorHandler
{
    public static function register(): void
    {
        error_reporting(E_ALL);
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if ((error_reporting() & $severity) === 0) {
                return false;
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        // Solo llegan aquí los errores del arranque (configuración, autoload);
        // los de cada petición los atiende Http\Kernel.
        set_exception_handler(static function (Throwable $e): void {
            error_log((string) $e);
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: text/plain; charset=UTF-8');
            }
            echo $e instanceof ConfigurationException
                ? 'Error de configuración: ' . $e->getMessage()
                : 'Ocurrió un error inesperado.';
        });
    }
}
