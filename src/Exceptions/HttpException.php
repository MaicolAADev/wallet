<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Error que se responde al cliente con un código HTTP concreto. */
final class HttpException extends RuntimeException
{
    public function __construct(private readonly int $status, string $message)
    {
        parent::__construct($message, $status);
    }

    public static function notFound(): self
    {
        return new self(404, 'La página no existe.');
    }

    public static function methodNotAllowed(): self
    {
        return new self(405, 'Método no permitido.');
    }

    public static function invalidCsrfToken(): self
    {
        return new self(403, 'La sesión expiró. Vuelve atrás, recarga la página e intenta de nuevo.');
    }

    public function status(): int
    {
        return $this->status;
    }
}
