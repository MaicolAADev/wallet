<?php

declare(strict_types=1);

namespace App\Stripe\Objects;

use App\Stripe\Payload;

/** Marca y últimos 4 dígitos de la tarjeta usada en un cargo. */
final class CardDetails
{
    public function __construct(
        public readonly string $brand,
        public readonly string $last4,
    ) {
    }

    public static function fromPayload(Payload $payload): self
    {
        return new self($payload->string('brand'), $payload->string('last4'));
    }

    public function label(): string
    {
        return ucfirst($this->brand) . ' •••• ' . $this->last4;
    }
}
