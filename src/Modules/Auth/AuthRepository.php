<?php

declare(strict_types=1);

namespace App\Modules\Auth;

use PDO;

class AuthRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function findByUsername(string $username): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.id, u.role_id, r.name AS role, u.name, u.username, u.password_hash, u.is_active
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.username = :username
             LIMIT 1'
        );
        $stmt->execute([':username' => $username]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.id, u.role_id, r.name AS role, u.name, u.username, u.is_active, u.created_at
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }
}
