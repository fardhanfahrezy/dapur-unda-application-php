<?php

declare(strict_types=1);

namespace App\Modules\Sales;

use App\Modules\Inventory\InventoryRepository;
use PDO;

class SalesRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function db(): PDO
    {
        return $this->db;
    }

    public function lockProductForSale(int $productId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.id, p.sku, p.name, p.selling_price, p.cost_price, p.stock_on_hand, p.minimum_stock, p.is_active,
                    ' . InventoryRepository::RESERVED_QTY_SCALAR_SQL . ' AS reserved_qty
             FROM products p
             WHERE p.id = :id
             FOR UPDATE'
        );
        $stmt->execute([':id' => $productId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createTransaction(string $invoiceNumber, int $cashierId, float $subtotal, float $totalAmount, ?string $notes): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO transactions (invoice_number, cashier_id, transaction_date, subtotal, discount_amount, total_amount, status, notes)
             VALUES (:invoice, :cashier_id, NOW(), :subtotal, 0.00, :total, 'PENDING', :notes)"
        );
        $stmt->execute([
            ':invoice'    => $invoiceNumber,
            ':cashier_id' => $cashierId,
            ':subtotal'   => $subtotal,
            ':total'      => $totalAmount,
            ':notes'      => $notes,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function createDetail(
        int $transactionId,
        int $productId,
        int $quantity,
        float $sellingPriceSnapshot,
        float $costPriceSnapshot,
        float $subtotal
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO transaction_details (transaction_id, product_id, quantity, selling_price_snapshot, cost_price_snapshot, subtotal)
             VALUES (:tx_id, :product_id, :qty, :selling_price, :cost_price, :subtotal)'
        );
        $stmt->execute([
            ':tx_id'         => $transactionId,
            ':product_id'    => $productId,
            ':qty'           => $quantity,
            ':selling_price' => $sellingPriceSnapshot,
            ':cost_price'    => $costPriceSnapshot,
            ':subtotal'      => $subtotal,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function paginate(?int $cashierId = null, ?string $status = null, ?string $search = null, int $limit = 15, int $offset = 0, ?string $from = null, ?string $to = null): array
    {
        $where = ' WHERE 1=1';
        $params = [];
        if ($cashierId !== null) {
            $where .= ' AND t.cashier_id = :cashier_id';
            $params[':cashier_id'] = $cashierId;
        }
        if ($status !== null && $status !== '') {
            $where .= ' AND t.status = :status';
            $params[':status'] = $status;
        }
        if ($from !== null && $from !== '') {
            $where .= ' AND t.transaction_date >= :from_dt';
            $params[':from_dt'] = $from . ' 00:00:00';
        }
        if ($to !== null && $to !== '') {
            $where .= ' AND t.transaction_date <= :to_dt';
            $params[':to_dt'] = $to . ' 23:59:59';
        }
        if ($search !== null && $search !== '') {
            $where .= ' AND (t.invoice_number LIKE :search_a OR u.name LIKE :search_b)';
            $like = '%' . $search . '%';
            $params[':search_a'] = $like;
            $params[':search_b'] = $like;
        }

        $countStmt = $this->db->prepare('SELECT COUNT(*) FROM transactions t JOIN users u ON u.id = t.cashier_id' . $where);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = 'SELECT t.id, t.invoice_number, t.cashier_id, u.name AS cashier_name, t.transaction_date,
                       t.subtotal, t.discount_amount, t.total_amount, t.status, t.notes
                FROM transactions t
                JOIN users u ON u.id = t.cashier_id' . $where . ' ORDER BY t.id DESC LIMIT :limit OFFSET :offset';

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
            'SELECT t.id, t.invoice_number, t.cashier_id, u.name AS cashier_name, t.transaction_date,
                    t.subtotal, t.discount_amount, t.total_amount, t.status, t.notes
             FROM transactions t
             JOIN users u ON u.id = t.cashier_id
             WHERE t.id = :id'
        );
        $stmt->execute([':id' => $id]);
        $tx = $stmt->fetch();
        if (!$tx) {
            return null;
        }

        $dStmt = $this->db->prepare(
            'SELECT td.id, td.product_id, p.sku, p.name AS product_name, td.quantity,
                    td.selling_price_snapshot, td.cost_price_snapshot, td.subtotal
             FROM transaction_details td
             JOIN products p ON p.id = td.product_id
             WHERE td.transaction_id = :tx_id'
        );
        $dStmt->execute([':tx_id' => $id]);
        $tx['details'] = $dStmt->fetchAll();

        $pStmt = $this->db->prepare(
            'SELECT id, payment_method, payment_provider, provider_order_id, amount, status, paid_at
             FROM payments WHERE transaction_id = :tx_id ORDER BY id DESC LIMIT 1'
        );
        $pStmt->execute([':tx_id' => $id]);
        $tx['payment'] = $pStmt->fetch() ?: null;

        return $tx;
    }
}
