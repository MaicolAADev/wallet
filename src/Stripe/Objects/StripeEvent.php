<?php

declare(strict_types=1);

namespace App\Stripe\Objects;

use App\Stripe\Payload;
use App\Stripe\StripeEventType;
use UnexpectedValueException;

/** Evento de webhook (evt_...). El objeto se lee con el tipo que corresponda al evento. */
final class StripeEvent
{
    private function __construct(
        public readonly string $id,
        public readonly string $type,
        private readonly Payload $object,
    ) {
    }

    /** @throws UnexpectedValueException si no tiene la forma de un evento */
    public static function fromPayload(Payload $payload): self
    {
        $object = $payload->optionalObject('data')?->optionalObject('object')
            ?? throw new UnexpectedValueException('El evento no trae data.object.');

        return new self($payload->string('id'), $payload->string('type'), $object);
    }

    /** null si la app no procesa este tipo de evento. */
    public function knownType(): ?StripeEventType
    {
        return StripeEventType::tryFrom($this->type);
    }

    public function checkoutSession(): CheckoutSession
    {
        return CheckoutSession::fromPayload($this->object);
    }

    public function paymentIntent(): PaymentIntent
    {
        return PaymentIntent::fromPayload($this->object);
    }

    public function charge(): Charge
    {
        return Charge::fromPayload($this->object);
    }

    public function dispute(): Dispute
    {
        return Dispute::fromPayload($this->object);
    }
}
