<?php

declare(strict_types=1);

namespace App\Modules\Product;

use App\Modules\Inventory\InventoryRepository;
use PDO;

class ProductRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function paginate(?string $search = null, ?int $categoryId = null, bool $onlyActive = false, int $limit = 24, int $offset = 0): array
    {
        [$where, $params] = $this->buildFilter($search, $categoryId, $onlyActive);

        $countStmt = $this->db->prepare('SELECT COUNT(*) FROM products p WHERE 1=1' . $where);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = 'SELECT p.id, p.category_id, c.name AS category_name, p.sku, p.name, p.selling_price, p.cost_price,
                       p.stock_on_hand, p.minimum_stock, p.photo_path, p.is_active,
                       GREATEST(0, CAST(p.stock_on_hand AS SIGNED) - COALESCE(res.reserved_qty, 0)) AS available_stock
                FROM products p
                JOIN categories c ON c.id = p.category_id
                LEFT JOIN (' . InventoryRepository::ACTIVE_RESERVATIONS_SUBQUERY . ') res ON res.product_id = p.id
                WHERE 1=1' . $where . ' ORDER BY p.id DESC LIMIT :limit OFFSET :offset';

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => $stmt->fetchAll(), 'total' => $total];
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.id, p.category_id, c.name AS category_name, p.sku, p.name, p.selling_price, p.cost_price,
                    p.stock_on_hand, p.minimum_stock, p.photo_path, p.is_active
             FROM products p
             JOIN categories c ON c.id = p.category_id
             WHERE p.id = :id'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function skuExists(string $sku, ?int $excludeId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM products WHERE sku = :sku';
        $params = [':sku' => $sku];
        if ($excludeId !== null) {
            $sql .= ' AND id <> :id';
            $params[':id'] = $excludeId;
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO products (category_id, sku, name, selling_price, cost_price, stock_on_hand, minimum_stock, photo_path, is_active)
             VALUES (:category_id, :sku, :name, :selling_price, :cost_price, :stock_on_hand, :minimum_stock, :photo_path, :is_active)'
        );
        $stmt->execute([
            ':category_id'   => (int) $data['category_id'],
            ':sku'           => $data['sku'],
            ':name'          => $data['name'],
            ':selling_price' => $data['selling_price'],
            ':cost_price'    => $data['cost_price'],
            ':stock_on_hand' => (int) ($data['stock_on_hand'] ?? 0),
            ':minimum_stock' => (int) ($data['minimum_stock'] ?? 0),
            ':photo_path'    => $data['photo_path'] ?? null,
            ':is_active'     => ($data['is_active'] ?? true) ? 1 : 0,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $stmt = $this->db->prepare(
            'UPDATE products
             SET category_id = :category_id, sku = :sku, name = :name,
                 selling_price = :selling_price, cost_price = :cost_price,
                 minimum_stock = :minimum_stock, photo_path = :photo_path, is_active = :is_active
             WHERE id = :id'
        );
        $stmt->execute([
            ':id'            => $id,
            ':category_id'   => (int) $data['category_id'],
            ':sku'           => $data['sku'],
            ':name'          => $data['name'],
            ':selling_price' => $data['selling_price'],
            ':cost_price'    => $data['cost_price'],
            ':minimum_stock' => (int) ($data['minimum_stock'] ?? 0),
            ':photo_path'    => $data['photo_path'] ?? null,
            ':is_active'     => ($data['is_active'] ?? true) ? 1 : 0,
        ]);
    }

    public function deactivate(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE products SET is_active = FALSE WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }

    /** @return array{0: string, 1: array} */
    private function buildFilter(?string $search, ?int $categoryId, bool $onlyActive): array
    {
        $where = '';
        $params = [];
        if ($onlyActive) {
            $where .= ' AND p.is_active = TRUE';
        }
        if ($categoryId !== null) {
            $where .= ' AND p.category_id = :category_id';
            $params[':category_id'] = $categoryId;
        }
        if ($search !== null && $search !== '') {
            $where .= ' AND (p.name LIKE :search_a OR p.sku LIKE :search_b)';
            $like = '%' . $search . '%';
            $params[':search_a'] = $like;
            $params[':search_b'] = $like;
        }
        return [$where, $params];
    }
}
