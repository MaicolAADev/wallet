<?php

declare(strict_types=1);

/**
 * Consultas de usuarios y billeteras.
 */
class UserRepository extends Repository
{
    private const SELECT = 'SELECT u.id, u.name, u.email, w.balance, w.currency
                              FROM users u
                              JOIN wallets w ON w.user_id = u.id';

    /**
     * Todos los usuarios con su saldo.
     *
     * @return User[]
     */
    public function all(): array
    {
        $rows = $this->db->query(self::SELECT . ' ORDER BY u.id')->fetchAll();
        return array_map([User::class, 'fromRow'], $rows);
    }

    /**
     * Busca un usuario por ID.
     *
     * @param int $id
     * @return User|null
     */
    public function find(int $id): ?User
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE u.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? User::fromRow($row) : null;
    }

    /**
     * Suma un monto al saldo de la billetera del usuario.
     *
     * @param int $userId
     * @param int $amount Monto en centavos.
     * @return void
     */
    public function addToBalance(int $userId, int $amount): void
    {
        $stmt = $this->db->prepare('UPDATE wallets SET balance = balance + :amount WHERE user_id = :user_id');
        $stmt->execute(['amount' => $amount, 'user_id' => $userId]);
    }
}
