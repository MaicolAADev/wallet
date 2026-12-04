<?php

declare(strict_types=1);

namespace App\Stripe;

use UnexpectedValueException;

/**
 * Lector tipado del JSON de Stripe. Es el único lugar donde se tocan los
 * arrays de la respuesta: cada campo se lee con su tipo y se declara si
 * es obligatorio o puede faltar, en vez de asumir que la clave existe.
 */
final class Payload
{
    /** @param array<array-key, mixed> $data */
    public function __construct(private readonly array $data)
    {
    }

    /** @throws UnexpectedValueException si no es un objeto JSON */
    public static function fromJson(string $json): self
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            throw new UnexpectedValueException('El contenido no es un objeto JSON válido.');
        }
        return new self($data);
    }

    /** @throws UnexpectedValueException si falta o no es texto */
    public function string(string $key): string
    {
        $value = $this->data[$key] ?? null;
        if (!is_string($value)) {
            throw new UnexpectedValueException("Stripe no envió el campo de texto \"{$key}\".");
        }
        return $value;
    }

    public function optionalString(string $key): ?string
    {
        $value = $this->data[$key] ?? null;
        return is_string($value) && $value !== '' ? $value : null;
    }

    /** @throws UnexpectedValueException si falta o no es entero */
    public function int(string $key): int
    {
        $value = $this->data[$key] ?? null;
        if (!is_int($value)) {
            throw new UnexpectedValueException("Stripe no envió el campo numérico \"{$key}\".");
        }
        return $value;
    }

    public function optionalInt(string $key): ?int
    {
        $value = $this->data[$key] ?? null;
        return is_int($value) ? $value : null;
    }

    /** Objeto anidado. Devuelve null si falta o si viene solo el ID (campo no expandido). */
    public function optionalObject(string $key): ?self
    {
        $value = $this->data[$key] ?? null;
        return is_array($value) ? new self($value) : null;
    }

    /**
     * ID de un objeto relacionado, venga como texto ("pi_123") o expandido
     * ({"id": "pi_123", ...}).
     */
    public function optionalId(string $key): ?string
    {
        return $this->optionalObject($key)?->optionalString('id') ?? $this->optionalString($key);
    }

    /** Texto que contiene un ID numérico (metadata), convertido a entero. */
    public function optionalNumericId(string $key): ?int
    {
        $value = $this->optionalString($key);
        return $value !== null && ctype_digit($value) && strlen($value) <= 18 ? (int) $value : null;
    }
}
