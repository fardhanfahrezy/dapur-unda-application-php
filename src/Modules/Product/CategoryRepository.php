<?php

declare(strict_types=1);

namespace App\Modules\Product;

use PDO;

class CategoryRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function all(): array
    {
        return $this->db->query('SELECT id, name, description, created_at FROM categories ORDER BY name ASC')->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT id, name, description, created_at FROM categories WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function nameExists(string $name): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM categories WHERE name = :name');
        $stmt->execute([':name' => $name]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function create(string $name, ?string $description): int
    {
        $stmt = $this->db->prepare('INSERT INTO categories (name, description) VALUES (:name, :description)');
        $stmt->execute([':name' => $name, ':description' => $description]);
        return (int) $this->db->lastInsertId();
    }
}
