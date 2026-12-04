<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Enums\Currency;
use App\Enums\WalletMovementType;
use App\Exceptions\WalletException;
use App\Models\Money;
use App\Models\User;
use App\Models\Wallet;
use InvalidArgumentException;

/**
 * Billeteras y su libro de movimientos.
 *
 * El saldo solo cambia con applyMovement(): cada cambio queda registrado
 * en wallet_movements con una referencia única, así el saldo siempre se
 * puede auditar y un mismo movimiento nunca se aplica dos veces.
 */
final class WalletRepository
{
    private const SELECT_WALLETS =
        'SELECT u.id, u.name, u.email, w.balance, w.currency
           FROM users u
           JOIN wallets w ON w.user_id = u.id';

    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<Wallet> */
    public function all(): array
    {
        $rows = $this->db->pdo()->query(self::SELECT_WALLETS . ' ORDER BY u.id')->fetchAll();
        return array_map(fn (array $row): Wallet => $this->hydrate($row), $rows);
    }

    public function findByUserId(int $userId): ?Wallet
    {
        $stmt = $this->db->pdo()->prepare(self::SELECT_WALLETS . ' WHERE u.id = :id');
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Registra un movimiento y actualiza el saldo en la misma transacción.
     *
     * @param Money  $amount    monto positivo; el signo lo pone $type
     * @param string $reference identificador único del movimiento (p. ej. "deposit:15")
     * @return bool true si se aplicó; false si esa referencia ya existía
     * @throws WalletException si la billetera no existe o es de otra moneda
     */
    public function applyMovement(
        int $userId,
        ?int $transactionId,
        WalletMovementType $type,
        Money $amount,
        string $reference,
    ): bool {
        if ($amount->amount <= 0) {
            throw new InvalidArgumentException('El monto de un movimiento debe ser positivo.');
        }

        return $this->db->transaction(function () use ($userId, $transactionId, $type, $amount, $reference): bool {
            $signedAmount = $type->sign() * $amount->amount;

            $insert = $this->db->pdo()->prepare(
                'INSERT INTO wallet_movements (user_id, transaction_id, type, amount, currency, reference)
                 VALUES (:user_id, :transaction_id, :type, :amount, :currency, :reference)
                 ON CONFLICT (reference) DO NOTHING
                 RETURNING id'
            );
            $insert->execute([
                'user_id' => $userId,
                'transaction_id' => $transactionId,
                'type' => $type->value,
                'amount' => $signedAmount,
                'currency' => $amount->currency->value,
                'reference' => $reference,
            ]);
            if ($insert->fetchColumn() === false) {
                return false;
            }

            $update = $this->db->pdo()->prepare(
                'UPDATE wallets SET balance = balance + :amount
                  WHERE user_id = :user_id AND currency = :currency'
            );
            $update->execute([
                'amount' => $signedAmount,
                'user_id' => $userId,
                'currency' => $amount->currency->value,
            ]);
            if ($update->rowCount() !== 1) {
                throw new WalletException(
                    "La billetera del usuario #{$userId} no existe o no está en {$amount->currency->code()}."
                );
            }

            return true;
        });
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): Wallet
    {
        return new Wallet(
            new User((int) $row['id'], (string) $row['name'], (string) $row['email']),
            Money::ofMinor((int) $row['balance'], Currency::from((string) $row['currency'])),
        );
    }
}
