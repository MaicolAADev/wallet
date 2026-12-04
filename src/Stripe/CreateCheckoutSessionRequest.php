<?php

declare(strict_types=1);

namespace App\Stripe;

use App\Config\Constants;
use App\Models\Money;

/** Datos para crear una sesión de Checkout de un depósito. */
final class CreateCheckoutSessionRequest
{
    public function __construct(
        public readonly int $transactionId,
        public readonly int $userId,
        public readonly Money $amount,
        public readonly string $customerEmail,
        public readonly string $description,
        public readonly string $successUrl,
        public readonly string $cancelUrl,
    ) {
    }

    /**
     * Parámetros con el formato de la API (form-urlencoded con corchetes,
     * que es lo que produce http_build_query con arrays anidados).
     *
     * @return array<string, mixed>
     */
    public function toParams(): array
    {
        // Se envía en la sesión y se repite en el PaymentIntent porque los
        // eventos payment_intent.* no traen la metadata de la sesión.
        $metadata = [
            'transaction_id' => (string) $this->transactionId,
            'user_id' => (string) $this->userId,
        ];

        return [
            'mode' => 'payment',
            'client_reference_id' => (string) $this->transactionId,
            'customer_email' => $this->customerEmail,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => $this->amount->currency->value,
                    'unit_amount' => $this->amount->amount,
                    'product_data' => [
                        'name' => Constants::CHECKOUT_PRODUCT_NAME,
                        'description' => $this->description,
                    ],
                ],
            ]],
            'metadata' => $metadata,
            'payment_intent_data' => ['metadata' => $metadata],
            'success_url' => $this->successUrl,
            'cancel_url' => $this->cancelUrl,
        ];
    }
}
