<?php

declare(strict_types=1);

namespace EvolutionCMS\ManagerTwoFactor;

use Closure;
use Illuminate\Database\ConnectionInterface;

/** Serializes factor verification, recovery consumption and settings changes per account. */
final class TwoFactorStore
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function read(int $userId): ?object
    {
        // A lagging read replica must never make an enrolled account appear unprotected.
        return $this->db->table('manager_two_factor')->useWritePdo()->where('user_id', $userId)->first();
    }

    public function locked(int $userId, Closure $operation): mixed
    {
        return $this->db->transaction(function () use ($userId, $operation): mixed {
            // The primary key also serializes the first enrollment of an account.
            $this->db->table('manager_two_factor')->insertOrIgnore(['user_id' => $userId]);
            $row = $this->db->table('manager_two_factor')->where('user_id', $userId)->lockForUpdate()->first();
            $result = $operation($row);
            $values = (array) $row;
            unset($values['user_id']);
            $this->db->table('manager_two_factor')->where('user_id', $userId)->update($values);

            return $result;
        });
    }
}
