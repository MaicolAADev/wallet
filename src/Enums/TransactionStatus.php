<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Estados de un depósito y sus transiciones permitidas.
 *
 * Stripe no garantiza el orden de los webhooks, así que un evento atrasado
 * puede traer un estado "viejo". Las transiciones que no aparecen aquí se
 * ignoran: por ejemplo, un depósito fallido nunca vuelve a "pendiente" y
 * uno exitoso solo puede pasar a "reembolsado".
 */
enum TransactionStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case SUCCEEDED = 'succeeded';
    case FAILED = 'failed';
    case CANCELED = 'canceled';
    case EXPIRED = 'expired';
    case REFUNDED = 'refunded';

    public function canTransitionTo(self $next): bool
    {
        return $next === $this || in_array($next, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pendiente',
            self::PROCESSING => 'En proceso',
            self::SUCCEEDED => 'Exitosa',
            self::FAILED => 'Fallida',
            self::CANCELED => 'Cancelada',
            self::EXPIRED => 'Expirada',
            self::REFUNDED => 'Reembolsada',
        };
    }

    /** Color del badge de Bootstrap. */
    public function color(): string
    {
        return match ($this) {
            self::PENDING => 'warning',
            self::PROCESSING => 'info',
            self::SUCCEEDED => 'success',
            self::FAILED => 'danger',
            self::CANCELED, self::EXPIRED, self::REFUNDED => 'secondary',
        };
    }

    /** @return list<self> */
    private function allowedTransitions(): array
    {
        return match ($this) {
            self::PENDING => [self::PROCESSING, self::SUCCEEDED, self::FAILED, self::CANCELED, self::EXPIRED],
            // Un pago rechazado se puede reintentar en la misma sesión de Checkout.
            self::FAILED => [self::PROCESSING, self::SUCCEEDED, self::CANCELED, self::EXPIRED],
            self::PROCESSING => [self::SUCCEEDED, self::FAILED, self::CANCELED],
            self::SUCCEEDED => [self::REFUNDED],
            self::CANCELED, self::EXPIRED, self::REFUNDED => [],
        };
    }
}
