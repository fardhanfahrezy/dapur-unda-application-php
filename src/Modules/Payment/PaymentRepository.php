<?php

declare(strict_types=1);

namespace App\Modules\Payment;

use App\Modules\Inventory\InventoryRepository;
use PDO;

class PaymentRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function db(): PDO
    {
        return $this->db;
    }

    public function findEventByIdempotencyKey(string $key): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT pe.id, pe.payment_id, p.transaction_id, p.payment_method, p.status, p.amount, p.snap_token, p.redirect_url
             FROM payment_events pe
             JOIN payments p ON p.id = pe.payment_id
             WHERE pe.idempotency_key = :key
             LIMIT 1'
        );
        $stmt->execute([':key' => $key]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function lockTransaction(int $transactionId): ?array
    {
        $stmt = $this->db->prepare('SELECT id, invoice_number, cashier_id, total_amount, status FROM transactions WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $transactionId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function getTransactionDetails(int $transactionId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, product_id, quantity FROM transaction_details WHERE transaction_id = :tx_id'
        );
        $stmt->execute([':tx_id' => $transactionId]);
        return $stmt->fetchAll();
    }

    public function findPendingPaymentByTransaction(int $transactionId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT id, transaction_id, payment_method, payment_provider, provider_order_id, snap_token, redirect_url, amount, status, expires_at
             FROM payments
             WHERE transaction_id = :tx_id AND status = 'PENDING'
             ORDER BY id DESC
             LIMIT 1"
        );
        $stmt->execute([':tx_id' => $transactionId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function lockProduct(int $productId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.id, p.name, p.stock_on_hand, p.minimum_stock,
                    ' . InventoryRepository::RESERVED_QTY_SCALAR_SQL . ' AS reserved_qty
             FROM products p
             WHERE p.id = :id
             FOR UPDATE'
        );
        $stmt->execute([':id' => $productId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function deductStock(int $productId, int $newStock): void
    {
        $stmt = $this->db->prepare('UPDATE products SET stock_on_hand = :stock WHERE id = :id');
        $stmt->execute([':stock' => $newStock, ':id' => $productId]);
    }

    public function insertStockMovement(int $productId, int $performedBy, int $detailId, int $quantityDelta): void
    {
        $stmt = $this->db->prepare(
            "INSERT INTO stock_movements (product_id, performed_by, transaction_detail_id, movement_type, quantity_delta, reference_type, reference_id, notes)
             VALUES (:product_id, :performed_by, :detail_id, 'SALE', :delta, 'TRANSACTION_DETAIL', :ref_id, 'Penjualan POS')"
        );
        $stmt->execute([
            ':product_id'   => $productId,
            ':performed_by' => $performedBy,
            ':detail_id'    => $detailId,
            ':delta'        => $quantityDelta,
            ':ref_id'       => (string) $detailId,
        ]);
    }

    public function createReservation(int $detailId, int $qty, string $expiresAt): void
    {
        $stmt = $this->db->prepare(
            "INSERT INTO stock_reservations (transaction_detail_id, reserved_quantity, status, expires_at)
             VALUES (:detail_id, :qty, 'ACTIVE', :expires_at)"
        );
        $stmt->execute([':detail_id' => $detailId, ':qty' => $qty, ':expires_at' => $expiresAt]);
    }

    public function updateReservationsForTransaction(int $transactionId, string $status): void
    {
        $stmt = $this->db->prepare(
            "UPDATE stock_reservations sr
             JOIN transaction_details td ON td.id = sr.transaction_detail_id
             SET sr.status = :status,
                 sr.released_at = CASE WHEN :status_check IN ('RELEASED', 'EXPIRED') THEN NOW() ELSE sr.released_at END
             WHERE td.transaction_id = :tx_id AND sr.status = 'ACTIVE'"
        );
        $stmt->execute([':status' => $status, ':status_check' => $status, ':tx_id' => $transactionId]);
    }

    public function createPayment(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO payments (transaction_id, payment_method, payment_provider, provider_order_id, snap_token, redirect_url, amount, status, paid_at, expires_at)
             VALUES (:tx_id, :method, :provider, :order_id, :snap_token, :redirect_url, :amount, :status, :paid_at, :expires_at)'
        );
        $stmt->execute([
            ':tx_id'        => $data['transaction_id'],
            ':method'       => $data['payment_method'],
            ':provider'     => $data['payment_provider'],
            ':order_id'     => $data['provider_order_id'],
            ':snap_token'   => $data['snap_token'],
            ':redirect_url' => $data['redirect_url'],
            ':amount'       => $data['amount'],
            ':status'       => $data['status'],
            ':paid_at'      => $data['paid_at'],
            ':expires_at'   => $data['expires_at'],
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function insertEvent(int $paymentId, string $eventType, ?string $providerStatus, ?string $idempotencyKey, array $eventData): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO payment_events (payment_id, event_type, provider_status, idempotency_key, event_data)
             VALUES (:payment_id, :event_type, :provider_status, :idem_key, :event_data)'
        );
        $stmt->execute([
            ':payment_id'      => $paymentId,
            ':event_type'      => $eventType,
            ':provider_status' => $providerStatus,
            ':idem_key'        => $idempotencyKey,
            ':event_data'      => json_encode($eventData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    public function lockPayment(int $paymentId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, transaction_id, payment_method, payment_provider, provider_order_id, amount, status, snap_token, redirect_url
             FROM payments WHERE id = :id FOR UPDATE'
        );
        $stmt->execute([':id' => $paymentId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findPaymentById(int $paymentId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.id, p.transaction_id, t.cashier_id, p.payment_method, p.payment_provider, p.provider_order_id, p.provider_transaction_id, p.snap_token, p.redirect_url, p.amount, p.status, p.paid_at, p.expires_at, p.last_status_check_at
             FROM payments p
             JOIN transactions t ON t.id = p.transaction_id
             WHERE p.id = :id'
        );
        $stmt->execute([':id' => $paymentId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return int[] */
    public function findExpiredPendingQrisIds(int $limit = 5): array
    {
        $stmt = $this->db->prepare(
            "SELECT id
             FROM payments
             WHERE payment_method = 'QRIS' AND status = 'PENDING' AND expires_at IS NOT NULL AND expires_at < NOW()
             ORDER BY expires_at ASC
             LIMIT :limit"
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function updatePaymentStatus(int $paymentId, string $status, ?string $providerTxId = null): void
    {
        $stmt = $this->db->prepare(
            "UPDATE payments
             SET status = :status,
                 provider_transaction_id = COALESCE(:provider_tx_id, provider_transaction_id),
                 paid_at = CASE WHEN :status_paid = 'PAID' AND paid_at IS NULL THEN NOW() ELSE paid_at END,
                 last_status_check_at = NOW()
             WHERE id = :id"
        );
        $stmt->execute([
            ':status'         => $status,
            ':status_paid'    => $status,
            ':provider_tx_id' => $providerTxId,
            ':id'             => $paymentId,
        ]);
    }

    public function updateTransactionStatus(int $transactionId, string $status): void
    {
        $stmt = $this->db->prepare('UPDATE transactions SET status = :status WHERE id = :id');
        $stmt->execute([':status' => $status, ':id' => $transactionId]);
    }
}
