<?php

declare(strict_types=1);

/**
 * Depósito a una billetera hecho con Stripe. Los montos están en centavos.
 */
class Transaction
{
    public const PENDING    = 'pending';
    public const PROCESSING = 'processing';
    public const SUCCEEDED  = 'succeeded';
    public const FAILED     = 'failed';
    public const CANCELED   = 'canceled';
    public const EXPIRED    = 'expired';

    /**
     * @param int                    $id
     * @param int                    $userId
     * @param int                    $amount
     * @param string                 $currency
     * @param string                 $status
     * @param string|null            $stripeSessionId
     * @param string|null            $stripePaymentIntentId
     * @param string|null            $failureMessage
     * @param DateTimeImmutable|null $creditedAt
     * @param DateTimeImmutable      $createdAt
     * @param DateTimeImmutable      $updatedAt
     * @param string|null            $userName
     */
    public function __construct(
        public readonly int $id,
        public readonly int $userId,
        public readonly int $amount,
        public readonly string $currency,
        public readonly string $status,
        public readonly ?string $stripeSessionId,
        public readonly ?string $stripePaymentIntentId,
        public readonly ?string $failureMessage,
        public readonly ?DateTimeImmutable $creditedAt,
        public readonly DateTimeImmutable $createdAt,
        public readonly DateTimeImmutable $updatedAt,
        public readonly ?string $userName = null
    ) {
    }

    /**
     * Crea el modelo a partir de una fila de la BD.
     *
     * @param array<string, mixed> $row
     * @return self
     */
    public static function fromRow(array $row): self
    {
        return new self(
            id: $row['id'],
            userId: $row['user_id'],
            amount: $row['amount'],
            currency: $row['currency'],
            status: $row['status'],
            stripeSessionId: $row['stripe_session_id'],
            stripePaymentIntentId: $row['stripe_payment_intent_id'],
            failureMessage: $row['failure_message'],
            creditedAt: self::date($row['credited_at']),
            createdAt: self::date($row['created_at']),
            updatedAt: self::date($row['updated_at']),
            userName: $row['user_name'] ?? null,
        );
    }

    /**
     * Convierte una fecha de PostgreSQL a la zona horaria de la app.
     *
     * @param string|null $value
     * @return DateTimeImmutable|null
     */
    private static function date(?string $value): ?DateTimeImmutable
    {
        return $value === null
            ? null
            : (new DateTimeImmutable($value))->setTimezone(new DateTimeZone(date_default_timezone_get()));
    }

    /**
     * Si el pago fue exitoso.
     *
     * @return bool
     */
    public function isSucceeded(): bool
    {
        return $this->status === self::SUCCEEDED;
    }

    /**
     * Si el monto ya se sumó a la billetera.
     *
     * @return bool
     */
    public function isCredited(): bool
    {
        return $this->creditedAt !== null;
    }

    /**
     * Si el estado local difiere del de Stripe y todavía se puede sincronizar.
     * Un depósito exitoso no se sincroniza porque su estado ya es final.
     *
     * @param string $stripeStatus Estado interno equivalente al de Stripe.
     * @return bool
     */
    public function needsSync(string $stripeStatus): bool
    {
        return !$this->isSucceeded() && $this->status !== $stripeStatus;
    }

    /**
     * ID para consultar en Stripe: el PaymentIntent si existe, si no la sesión.
     *
     * @return string|null
     */
    public function stripeId(): ?string
    {
        return $this->stripePaymentIntentId ?? $this->stripeSessionId;
    }
}
