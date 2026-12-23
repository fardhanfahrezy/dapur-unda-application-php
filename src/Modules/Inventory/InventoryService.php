<?php

declare(strict_types=1);

namespace App\Modules\Inventory;

use App\Core\Pagination;
use App\Modules\Audit\AuditService;
use App\Modules\Outbox\OutboxPublisher;
use App\Modules\Outbox\OutboxRepository;
use App\Shared\Exceptions\HttpException;

final class InventoryService
{
    public function __construct(
        private readonly InventoryRepository $repo,
        private readonly OutboxRepository $outbox,
        private readonly OutboxPublisher $publisher,
        private readonly AuditService $audit
    ) {
    }

    public function overview(?int $page = null, ?int $limit = null, ?string $search = null): array
    {
        $pg = Pagination::resolve($page, $limit, 18, 200);
        $res = $this->repo->getStockOverview($pg['limit'], $pg['offset'], $search);
        return Pagination::envelope($res['items'], $res['total'], $pg['page'], $pg['limit']);
    }

    public function movements(int $limit = 100, ?int $productId = null): array
    {
        return $this->repo->getMovements(max(1, min(500, $limit)), $productId);
    }

    public function adjustStock(int $actorId, int $productId, string $movementType, int $quantityDelta, ?string $notes = null): array
    {
        $allowed = ['RESTOCK', 'ADJUSTMENT_IN', 'ADJUSTMENT_OUT', 'RETURN'];
        if (!in_array($movementType, $allowed, true)) {
            throw new HttpException(422, 'INVALID_MOVEMENT_TYPE', 'Tipe pergerakan stok tidak valid.');
        }
        if ($quantityDelta === 0) {
            throw new HttpException(422, 'INVALID_QUANTITY', 'Perubahan stok tidak boleh nol.');
        }
        if ($movementType === 'ADJUSTMENT_OUT' && $quantityDelta > 0) {
            throw new HttpException(422, 'INVALID_QUANTITY', 'ADJUSTMENT_OUT harus bernilai negatif.');
        }
        if ($movementType !== 'ADJUSTMENT_OUT' && $quantityDelta < 0) {
            throw new HttpException(422, 'INVALID_QUANTITY', "{$movementType} harus bernilai positif.");
        }

        $pdo = $this->repo->db();
        $pdo->beginTransaction();
        try {
            $product = $this->repo->lockProduct($productId);
            if ($product === null) {
                throw new HttpException(404, 'PRODUCT_NOT_FOUND', 'Produk tidak ditemukan.');
            }

            $newStock = (int) $product['stock_on_hand'] + $quantityDelta;
            $reserved = (int) ($product['reserved_qty'] ?? 0);
            if ($newStock < 0) {
                throw new HttpException(409, 'NEGATIVE_STOCK', 'Stok akhir tidak boleh negatif.');
            }
            if ($newStock < $reserved) {
                throw new HttpException(409, 'RESERVED_STOCK_CONFLICT', "Stok tidak boleh kurang dari jumlah reservasi QRIS aktif ({$reserved}).");
            }

            $this->repo->updateStockOnHand($productId, $newStock);
            $movementId = $this->repo->insertMovement(
                $productId,
                $actorId,
                null,
                $movementType,
                $quantityDelta,
                'MANUAL_ADJUSTMENT',
                null,
                $notes
            );

            $this->outbox->enqueue('STOCK_UPDATED', 'PRODUCT', $productId, [
                'product_id'    => $productId,
                'stock_on_hand' => $newStock,
                'movement_type' => $movementType,
            ]);

            if ($newStock <= (int) $product['minimum_stock']) {
                $this->outbox->enqueue('LOW_STOCK_ALERT', 'PRODUCT', $productId, [
                    'product_id'    => $productId,
                    'name'          => $product['name'],
                    'stock_on_hand' => $newStock,
                    'minimum_stock' => (int) $product['minimum_stock'],
                ]);
            }

            $this->audit->log($actorId, 'STOCK_ADJUSTED', 'PRODUCT', $productId, [
                'movement_type'  => $movementType,
                'quantity_delta' => $quantityDelta,
                'new_stock'      => $newStock,
            ]);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $this->publisher->flush();

        return [
            'movement_id'   => $movementId,
            'product_id'    => $productId,
            'stock_on_hand' => $newStock,
        ];
    }
}
