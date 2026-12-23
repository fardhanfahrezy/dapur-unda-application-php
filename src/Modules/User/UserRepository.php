<?php

declare(strict_types=1);

namespace App\Modules\User;

use PDO;

class UserRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function all(): array
    {
        $stmt = $this->db->query(
            'SELECT u.id, u.role_id, r.name AS role, u.name, u.username, u.is_active, u.created_at
             FROM users u
             JOIN roles r ON r.id = u.role_id
             ORDER BY u.id DESC'
        );
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.id, u.role_id, r.name AS role, u.name, u.username, u.is_active, u.created_at
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.id = :id'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function roleExists(int $roleId): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM roles WHERE id = :id');
        $stmt->execute([':id' => $roleId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function usernameExists(string $username, ?int $excludeId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM users WHERE username = :username';
        $params = [':username' => $username];
        if ($excludeId !== null) {
            $sql .= ' AND id <> :id';
            $params[':id'] = $excludeId;
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function create(int $roleId, string $name, string $username, string $passwordHash): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO users (role_id, name, username, password_hash, is_active) VALUES (:role_id, :name, :username, :password_hash, TRUE)'
        );
        $stmt->execute([
            ':role_id'       => $roleId,
            ':name'          => $name,
            ':username'      => $username,
            ':password_hash' => $passwordHash,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, int $roleId, string $name): void
    {
        $stmt = $this->db->prepare('UPDATE users SET role_id = :role_id, name = :name WHERE id = :id');
        $stmt->execute([':role_id' => $roleId, ':name' => $name, ':id' => $id]);
    }

    public function setActive(int $id, bool $active): void
    {
        $stmt = $this->db->prepare('UPDATE users SET is_active = :active WHERE id = :id');
        $stmt->execute([':active' => $active ? 1 : 0, ':id' => $id]);
    }
}
