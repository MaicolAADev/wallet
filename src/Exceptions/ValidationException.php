<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Datos de entrada inválidos, con un mensaje por campo. */
final class ValidationException extends RuntimeException
{
    /** @param array<string, string> $errors campo => mensaje */
    public function __construct(private readonly array $errors)
    {
        parent::__construct(implode(' ', $errors));
    }

    public static function forField(string $field, string $message): self
    {
        return new self([$field => $message]);
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function has(string $field): bool
    {
        return isset($this->errors[$field]);
    }
}
