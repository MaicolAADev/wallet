<?php

declare(strict_types=1);

namespace App\Stripe\Exceptions;

use RuntimeException;

/** Error de red o respuesta 4xx/5xx de la API de Stripe. */
final class StripeApiException extends RuntimeException
{
    private const NETWORK_ERROR = 0;

    public function __construct(string $message, private readonly int $httpStatus = self::NETWORK_ERROR)
    {
        parent::__construct($message, $httpStatus);
    }

    public static function network(string $error): self
    {
        return new self('No se pudo conectar con Stripe: ' . $error);
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }

    public function isNotFound(): bool
    {
        return $this->httpStatus === 404;
    }

    /** Errores transitorios: red, petición idempotente en curso (409), rate limit (429) o falla de Stripe (5xx). */
    public function isRetryable(): bool
    {
        return $this->httpStatus === self::NETWORK_ERROR
            || $this->httpStatus === 409
            || $this->httpStatus === 429
            || $this->httpStatus >= 500;
    }
}
