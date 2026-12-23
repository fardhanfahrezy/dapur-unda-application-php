<?php

declare(strict_types=1);

namespace App\Modules\Payment;

use App\Modules\Audit\AuditService;
use App\Modules\Outbox\OutboxPublisher;
use App\Modules\Outbox\OutboxRepository;
use App\Shared\Exceptions\HttpException;

final class PaymentService
{
    public function __construct(
        private readonly PaymentRepository $repo,
        private readonly PaymentGatewayInterface $gateway,
        private readonly OutboxRepository $outbox,
        private readonly OutboxPublisher $publisher,
        private readonly AuditService $audit
    ) {
    }

    public function payCash(int $actorId, int $transactionId, float $amountReceived, string $idempotencyKey, string $actorRole = 'CASHIER'): array
    {
        $existing = $this->repo->findEventByIdempotencyKey($idempotencyKey);
        if ($existing !== null) {
            $payment = $this->repo->findPaymentById((int) $existing['payment_id']) ?? $existing;
            $this->assertOwnership($payment['cashier_id'] ?? null, $actorId, $actorRole);
            return $payment;
        }

        $pdo = $this->repo->db();
        $pdo->beginTransaction();
        try {
            $tx = $this->repo->lockTransaction($transactionId);
            if ($tx === null) {
                throw new HttpException(404, 'TRANSACTION_NOT_FOUND', 'Transaksi tidak ditemukan.');
            }
            $this->assertOwnership($tx['cashier_id'] ?? null, $actorId, $actorRole);
            if ($tx['status'] !== 'PENDING') {
                throw new HttpException(409, 'INVALID_TRANSACTION_STATUS', 'Transaksi sudah diproses sebelumnya.');
            }
            if ($amountReceived < (float) $tx['total_amount']) {
                throw new HttpException(422, 'INSUFFICIENT_PAYMENT', 'Jumlah uang tunai kurang dari total transaksi.');
            }

            $details = $this->repo->getTransactionDetails($transactionId);
            usort($details, static fn(array $a, array $b): int => (int) $a['product_id'] <=> (int) $b['product_id']);
            foreach ($details as $detail) {
                $product = $this->repo->lockProduct((int) $detail['product_id']);
                $available = $product !== null ? ((int) $product['stock_on_hand'] - (int) $product['reserved_qty']) : 0;
                if ($product === null || $available < (int) $detail['quantity']) {
                    throw new HttpException(409, 'INSUFFICIENT_STOCK', 'Stok tersedia tidak mencukupi saat penyelesaian pembayaran.');
                }

                $this->deductStockAndEmitEvents(
                    (int) $detail['product_id'],
                    $actorId,
                    (int) $detail['id'],
                    (int) $detail['quantity'],
                    $product
                );
            }

            $paymentId = $this->repo->createPayment([
                'transaction_id'    => $transactionId,
                'payment_method'    => 'CASH',
                'payment_provider'  => null,
                'provider_order_id' => null,
                'snap_token'        => null,
                'redirect_url'      => null,
                'amount'            => (float) $tx['total_amount'],
                'status'            => 'PAID',
                'paid_at'           => date('Y-m-d H:i:s'),
                'expires_at'        => null,
            ]);

            $this->repo->insertEvent($paymentId, 'CASH_PAYMENT_CONFIRMED', 'PAID', $idempotencyKey, [
                'amount_received' => $amountReceived,
                'change'          => round($amountReceived - (float) $tx['total_amount'], 2),
            ]);
            $this->repo->updateTransactionStatus($transactionId, 'COMPLETED');

            $this->outbox->enqueue('TRANSACTION_COMPLETED', 'TRANSACTION', $transactionId, [
                'transaction_id' => $transactionId,
                'payment_method' => 'CASH',
                'total_amount'   => (float) $tx['total_amount'],
            ]);
            $this->outbox->enqueue('DASHBOARD_UPDATED', 'DASHBOARD', $transactionId, [
                'transaction_id' => $transactionId,
            ]);

            $this->audit->log($actorId, 'CASH_PAYMENT_PAID', 'PAYMENT', $paymentId, [
                'transaction_id' => $transactionId,
                'amount'         => (float) $tx['total_amount'],
            ]);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $this->publisher->flush();

        $payment = $this->repo->findPaymentById($paymentId) ?? [];
        $payment['change_amount'] = round($amountReceived - (float) $payment['amount'], 2);
        return $payment;
    }

    public function createQris(int $actorId, int $transactionId, string $idempotencyKey, string $actorRole = 'CASHIER'): array
    {
        $existing = $this->repo->findEventByIdempotencyKey($idempotencyKey);
        if ($existing !== null) {
            $payment = $this->repo->findPaymentById((int) $existing['payment_id']) ?? $existing;
            $this->assertOwnership($payment['cashier_id'] ?? null, $actorId, $actorRole);
            return $payment;
        }

        $this->reconcileExpiredQris($actorId);

        $pendingPayment = $this->repo->findPendingPaymentByTransaction($transactionId);
        if ($pendingPayment !== null) {
            $full = $this->repo->findPaymentById((int) $pendingPayment['id']) ?? $pendingPayment;
            $this->assertOwnership($full['cashier_id'] ?? null, $actorId, $actorRole);
            return $full;
        }

        $pdo = $this->repo->db();
        $pdo->beginTransaction();
        try {
            $tx = $this->repo->lockTransaction($transactionId);
            if ($tx === null) {
                throw new HttpException(404, 'TRANSACTION_NOT_FOUND', 'Transaksi tidak ditemukan.');
            }
            $this->assertOwnership($tx['cashier_id'] ?? null, $actorId, $actorRole);
            if ($tx['status'] !== 'PENDING') {
                throw new HttpException(409, 'INVALID_TRANSACTION_STATUS', 'Transaksi tidak dalam status PENDING.');
            }

            $details = $this->repo->getTransactionDetails($transactionId);
            usort($details, static fn(array $a, array $b): int => (int) $a['product_id'] <=> (int) $b['product_id']);
            foreach ($details as $detail) {
                $product = $this->repo->lockProduct((int) $detail['product_id']);
                $available = $product !== null ? ((int) $product['stock_on_hand'] - (int) $product['reserved_qty']) : 0;
                if ($product === null || $available < (int) $detail['quantity']) {
                    throw new HttpException(409, 'INSUFFICIENT_STOCK', 'Stok tersedia tidak mencukupi untuk reservasi QRIS.');
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        // Call Midtrans outside DB row locks
        $orderId = 'POS-' . $tx['invoice_number'] . '-' . random_int(100, 999);
        $snap = $this->gateway->createPayment([
            'order_id' => $orderId,
            'amount'   => (float) $tx['total_amount'],
        ]);

        $pdo->beginTransaction();
        try {
            $txLocked = $this->repo->lockTransaction($transactionId);
            if ($txLocked === null || $txLocked['status'] !== 'PENDING') {
                throw new HttpException(409, 'INVALID_TRANSACTION_STATUS', 'Transaksi tidak lagi dalam status PENDING.');
            }
            $againPending = $this->repo->findPendingPaymentByTransaction($transactionId);
            if ($againPending !== null) {
                $pdo->commit();
                return $againPending;
            }

            // Re-lock products and re-check available stock after releasing locks for Midtrans call.
            foreach ($details as $detail) {
                $product = $this->repo->lockProduct((int) $detail['product_id']);
                $available = $product !== null ? ((int) $product['stock_on_hand'] - (int) $product['reserved_qty']) : 0;
                if ($product === null || $available < (int) $detail['quantity']) {
                    throw new HttpException(409, 'INSUFFICIENT_STOCK', 'Stok tersedia tidak lagi mencukupi saat menyimpan reservasi QRIS.');
                }
            }

            $expiresAt = date('Y-m-d H:i:s', time() + 900);
            foreach ($details as $detail) {
                $this->repo->createReservation((int) $detail['id'], (int) $detail['quantity'], $expiresAt);
            }

            $paymentId = $this->repo->createPayment([
                'transaction_id'    => $transactionId,
                'payment_method'    => 'QRIS',
                'payment_provider'  => 'MIDTRANS',
                'provider_order_id' => $orderId,
                'snap_token'        => $snap['snap_token'],
                'redirect_url'      => $snap['redirect_url'],
                'amount'            => (float) $txLocked['total_amount'],
                'status'            => 'PENDING',
                'paid_at'           => null,
                'expires_at'        => $expiresAt,
            ]);

            $this->repo->insertEvent($paymentId, 'QRIS_SNAP_CREATED', 'pending', $idempotencyKey, [
                'provider_order_id' => $orderId,
            ]);

            $this->audit->log($actorId, 'QRIS_PAYMENT_CREATED', 'PAYMENT', $paymentId, [
                'transaction_id'    => $transactionId,
                'provider_order_id' => $orderId,
            ]);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return $this->repo->findPaymentById($paymentId) ?? [];
    }

    public function pollQrisStatus(int $actorId, int $paymentId, string $actorRole = 'CASHIER'): array
    {
        $payment = $this->repo->findPaymentById($paymentId);
        if ($payment === null) {
            throw new HttpException(404, 'PAYMENT_NOT_FOUND', 'Pembayaran tidak ditemukan.');
        }
        $this->assertOwnership($payment['cashier_id'] ?? null, $actorId, $actorRole);

        if ($payment['payment_method'] !== 'QRIS' || $payment['status'] !== 'PENDING') {
            return $payment;
        }

        $gwStatus = $this->gateway->getPaymentStatus((string) $payment['provider_order_id']);
        $returnedOrderId = $gwStatus['order_id'] ?? null;
        if ($returnedOrderId !== null && $returnedOrderId !== '' && $returnedOrderId !== (string) $payment['provider_order_id']) {
            throw new HttpException(409, 'ORDER_ID_MISMATCH', 'Order ID pembayaran dari Midtrans tidak sesuai.');
        }
        $mapped = $this->mapMidtransStatus($gwStatus['transaction_status']);

        $pdo = $this->repo->db();
        $pdo->beginTransaction();
        try {
            $locked = $this->repo->lockPayment($paymentId);
            if ($locked === null || $locked['status'] !== 'PENDING') {
                $pdo->commit();
                return $this->repo->findPaymentById($paymentId) ?? $payment;
            }

            if ($mapped === 'PAID') {
                $gross = (float) ($gwStatus['gross_amount'] ?? $locked['amount']);
                if (abs($gross - (float) $locked['amount']) > 0.01) {
                    throw new HttpException(409, 'AMOUNT_MISMATCH', 'Nominal pembayaran dari Midtrans tidak sesuai.');
                }

                $txId = (int) $locked['transaction_id'];
                $details = $this->repo->getTransactionDetails($txId);
                foreach ($details as $detail) {
                    $product = $this->repo->lockProduct((int) $detail['product_id']);
                    if ($product !== null) {
                        $this->deductStockAndEmitEvents(
                            (int) $detail['product_id'],
                            $actorId,
                            (int) $detail['id'],
                            (int) $detail['quantity'],
                            $product
                        );
                    }
                }

                $this->repo->updateReservationsForTransaction($txId, 'CONSUMED');
                $this->repo->updatePaymentStatus($paymentId, 'PAID', $gwStatus['transaction_id']);
                $this->repo->updateTransactionStatus($txId, 'COMPLETED');
                $this->repo->insertEvent(
                    $paymentId,
                    'QRIS_POLL_VERIFIED',
                    $gwStatus['transaction_status'],
                    'poll-paid-' . $paymentId,
                    $gwStatus['raw']
                );

                $this->outbox->enqueue('TRANSACTION_COMPLETED', 'TRANSACTION', $txId, [
                    'transaction_id' => $txId,
                    'payment_method' => 'QRIS',
                    'total_amount'   => (float) $locked['amount'],
                ]);
                $this->outbox->enqueue('DASHBOARD_UPDATED', 'DASHBOARD', $txId, ['transaction_id' => $txId]);
                $this->audit->log($actorId, 'QRIS_PAYMENT_PAID', 'PAYMENT', $paymentId, ['transaction_id' => $txId]);
            } elseif (in_array($mapped, ['EXPIRED', 'FAILED'], true)) {
                $txId = (int) $locked['transaction_id'];
                $resStatus = $mapped === 'EXPIRED' ? 'EXPIRED' : 'RELEASED';
                $this->repo->updateReservationsForTransaction($txId, $resStatus);
                $this->repo->updatePaymentStatus($paymentId, $mapped, $gwStatus['transaction_id']);
                $this->repo->updateTransactionStatus($txId, 'CANCELLED');
                $this->repo->insertEvent(
                    $paymentId,
                    'QRIS_POLL_TERMINAL',
                    $gwStatus['transaction_status'],
                    'poll-term-' . $paymentId . '-' . $mapped,
                    $gwStatus['raw']
                );
            } else {
                $this->repo->updatePaymentStatus($paymentId, 'PENDING', $gwStatus['transaction_id']);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        if ($mapped === 'PAID') {
            $this->publisher->flush();
        }

        return $this->repo->findPaymentById($paymentId) ?? [];
    }

    private function deductStockAndEmitEvents(
        int $productId,
        int $actorId,
        int $detailId,
        int $quantity,
        array $product
    ): void {
        $newStock = max(0, (int) $product['stock_on_hand'] - $quantity);
        $this->repo->deductStock($productId, $newStock);
        $this->repo->insertStockMovement($productId, $actorId, $detailId, -1 * $quantity);

        $this->outbox->enqueue('STOCK_UPDATED', 'PRODUCT', $productId, [
            'product_id'    => $productId,
            'stock_on_hand' => $newStock,
        ]);
        if ($newStock <= (int) $product['minimum_stock']) {
            $this->outbox->enqueue('LOW_STOCK_ALERT', 'PRODUCT', $productId, [
                'product_id'    => $productId,
                'name'          => $product['name'],
                'stock_on_hand' => $newStock,
                'minimum_stock' => (int) $product['minimum_stock'],
            ]);
        }
    }

    /**
     * shortcut: runs opportunistically on checkout/QRIS requests instead of a background cron;
     * move to a scheduled worker if QRIS volume grows or many abandoned orders expire at once.
     */
    public function reconcileExpiredQris(int $actorId): void
    {
        foreach ($this->repo->findExpiredPendingQrisIds(5) as $expiredPaymentId) {
            try {
                $this->pollQrisStatus($actorId, $expiredPaymentId, 'ADMIN');
            } catch (\Throwable) {
                // Keep checkout moving if Midtrans is unreachable; retry on next request.
            }
        }
    }

    private function assertOwnership(mixed $cashierId, int $actorId, string $actorRole): void
    {
        if (strtoupper($actorRole) === 'ADMIN') {
            return;
        }
        if ($cashierId !== null && (int) $cashierId !== $actorId) {
            throw new HttpException(403, 'FORBIDDEN', 'Kasir hanya dapat memproses transaksi miliknya sendiri.');
        }
    }

    private function mapMidtransStatus(string $status): string
    {
        return match (strtolower(trim($status))) {
            'settlement', 'capture'     => 'PAID',
            'expire'                    => 'EXPIRED',
            'deny', 'cancel', 'failure' => 'FAILED',
            'pending'                   => 'PENDING',
            default                     => throw new HttpException(409, 'UNKNOWN_PAYMENT_STATUS', "Status pembayaran Midtrans tidak dikenali: {$status}"),
        };
    }
}
