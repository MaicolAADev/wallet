<?php

declare(strict_types=1);

/**
 * Usuario con su billetera
 */
class User
{
    /**
     * @param int    $id
     * @param string $name
     * @param string $email
     * @param int    $balance
     * @param string $currency
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $email,
        public readonly int $balance,
        public readonly string $currency
    ) {
    }

    /**
     * Crea el modelo a partir de una fila de la BD.
     *
     * @param array{id: int, name: string, email: string, balance: int, currency: string} $row
     * @return self
     */
    public static function fromRow(array $row): self
    {
        return new self(
            id: $row['id'],
            name: $row['name'],
            email: $row['email'],
            balance: $row['balance'],
            currency: $row['currency'],
        );
    }
}
