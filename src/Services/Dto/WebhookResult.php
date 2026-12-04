<?php

declare(strict_types=1);

namespace App\Services\Dto;

use App\Enums\WebhookOutcome;
use App\Models\Transaction;

final class WebhookResult
{
    private function __construct(
        public readonly WebhookOutcome $outcome,
        public readonly ?Transaction $transaction = null,
        public readonly ?string $reason = null,
    ) {
    }

    public static function processed(?Transaction $transaction): self
    {
        return new self(WebhookOutcome::PROCESSED, $transaction);
    }

    public static function ignored(): self
    {
        return new self(WebhookOutcome::IGNORED);
    }

    public static function duplicate(): self
    {
        return new self(WebhookOutcome::DUPLICATE);
    }

    public static function rejected(string $reason): self
    {
        return new self(WebhookOutcome::REJECTED, null, $reason);
    }

    /** @return array<string, string|int|bool|null> cuerpo de la respuesta JSON */
    public function toResponseBody(): array
    {
        return [
            'received' => true,
            'outcome' => $this->outcome->value,
            'transaction_id' => $this->transaction?->id,
            'status' => $this->transaction?->status->value,
            'reason' => $this->reason,
        ];
    }
}
