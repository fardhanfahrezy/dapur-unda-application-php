<?php

declare(strict_types=1);

namespace App\Modules\Expense;

use PDO;

class ExpenseRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function all(?string $from = null, ?string $to = null): array
    {
        $sql = 'SELECT e.id, e.created_by, u.username, e.expense_category, e.description, e.amount, e.expense_date, e.created_at
                FROM expenses e
                JOIN users u ON u.id = e.created_by
                WHERE 1=1';
        $params = [];
        if ($from !== null && $from !== '') {
            $sql .= ' AND e.expense_date >= :from_date';
            $params[':from_date'] = $from;
        }
        if ($to !== null && $to !== '') {
            $sql .= ' AND e.expense_date <= :to_date';
            $params[':to_date'] = $to;
        }
        $sql .= ' ORDER BY e.expense_date DESC, e.id DESC LIMIT 500';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, created_by, expense_category, description, amount, expense_date, created_at FROM expenses WHERE id = :id'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(int $createdBy, string $category, string $description, float $amount, string $expenseDate): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO expenses (created_by, expense_category, description, amount, expense_date)
             VALUES (:created_by, :category, :description, :amount, :expense_date)'
        );
        $stmt->execute([
            ':created_by'   => $createdBy,
            ':category'     => $category,
            ':description'  => $description,
            ':amount'       => $amount,
            ':expense_date' => $expenseDate,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, string $category, string $description, float $amount, string $expenseDate): void
    {
        $stmt = $this->db->prepare(
            'UPDATE expenses SET expense_category = :category, description = :description, amount = :amount, expense_date = :expense_date WHERE id = :id'
        );
        $stmt->execute([
            ':id'           => $id,
            ':category'     => $category,
            ':description'  => $description,
            ':amount'       => $amount,
            ':expense_date' => $expenseDate,
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->db->prepare('DELETE FROM expenses WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }
}
