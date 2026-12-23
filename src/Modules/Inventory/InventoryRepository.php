<?php

declare(strict_types=1);

namespace App\Modules\Inventory;

use PDO;

class InventoryRepository
{
    public const ACTIVE_RESERVATIONS_SUBQUERY = '
        SELECT td.product_id, SUM(sr.reserved_quantity) AS reserved_qty
        FROM stock_reservations sr
        JOIN transaction_details td ON td.id = sr.transaction_detail_id
        WHERE sr.status = "ACTIVE"
        GROUP BY td.product_id
    ';

    public const RESERVED_QTY_SCALAR_SQL = '
        COALESCE((
            SELECT SUM(sr.reserved_quantity)
            FROM stock_reservations sr
            JOIN transaction_details td ON td.id = sr.transaction_detail_id
            WHERE td.product_id = p.id AND sr.status = "ACTIVE"
        ), 0)
    ';

    public function __construct(private readonly PDO $db)
    {
    }

    public function getStockOverview(int $limit = 18, int $offset = 0, ?string $search = null): array
    {
        $where = '';
        $params = [];
        if ($search !== null && $search !== '') {
            $where = ' WHERE p.name LIKE :search_a OR p.sku LIKE :search_b';
            $like = '%' . $search . '%';
            $params[':search_a'] = $like;
            $params[':search_b'] = $like;
        }

        $countStmt = $this->db->prepare('SELECT COUNT(*) FROM products p' . $where);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = 'SELECT p.id, p.sku, p.name, c.name AS category_name, p.stock_on_hand, p.minimum_stock, p.photo_path, p.is_active,
                       COALESCE(res.reserved_qty, 0) AS reserved_stock,
                       GREATEST(0, CAST(p.stock_on_hand AS SIGNED) - COALESCE(res.reserved_qty, 0)) AS available_stock
                FROM products p
                JOIN categories c ON c.id = p.category_id
                LEFT JOIN (' . self::ACTIVE_RESERVATIONS_SUBQUERY . ') res ON res.product_id = p.id'
                . $where . ' ORDER BY available_stock ASC, p.name ASC LIMIT :limit OFFSET :offset';

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => $stmt->fetchAll(), 'total' => $total];
    }

    public function getMovements(int $limit = 100, ?int $productId = null): array
    {
        $sql = 'SELECT sm.id, sm.product_id, p.sku, p.name AS product_name, sm.performed_by, u.username,
                       sm.transaction_detail_id, sm.movement_type, sm.quantity_delta, sm.notes, sm.created_at
                FROM stock_movements sm
                JOIN products p ON p.id = sm.product_id
                JOIN users u ON u.id = sm.performed_by';
        $params = [];
        if ($productId !== null) {
            $sql .= ' WHERE sm.product_id = :product_id';
            $params[':product_id'] = $productId;
        }
        $sql .= ' ORDER BY sm.id DESC LIMIT :limit';

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function lockProduct(int $productId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.id, p.name, p.stock_on_hand, p.minimum_stock, p.is_active,
                    ' . self::RESERVED_QTY_SCALAR_SQL . ' AS reserved_qty
             FROM products p
             WHERE p.id = :id
             FOR UPDATE'
        );
        $stmt->execute([':id' => $productId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function updateStockOnHand(int $productId, int $newStock): void
    {
        $stmt = $this->db->prepare('UPDATE products SET stock_on_hand = :stock WHERE id = :id');
        $stmt->execute([':stock' => $newStock, ':id' => $productId]);
    }

    public function insertMovement(
        int $productId,
        int $performedBy,
        ?int $transactionDetailId,
        string $movementType,
        int $quantityDelta,
        ?string $referenceType,
        ?string $referenceId,
        ?string $notes
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO stock_movements (product_id, performed_by, transaction_detail_id, movement_type, quantity_delta, reference_type, reference_id, notes)
             VALUES (:product_id, :performed_by, :detail_id, :movement_type, :delta, :ref_type, :ref_id, :notes)'
        );
        $stmt->execute([
            ':product_id'    => $productId,
            ':performed_by'  => $performedBy,
            ':detail_id'     => $transactionDetailId,
            ':movement_type' => $movementType,
            ':delta'         => $quantityDelta,
            ':ref_type'      => $referenceType,
            ':ref_id'        => $referenceId,
            ':notes'         => $notes,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function db(): PDO
    {
        return $this->db;
    }
}
