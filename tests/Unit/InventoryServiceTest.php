<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Audit\AuditRepository;
use App\Modules\Audit\AuditService;
use App\Modules\Inventory\InventoryRepository;
use App\Modules\Inventory\InventoryService;
use App\Modules\Outbox\OutboxPublisher;
use App\Modules\Outbox\OutboxRepository;
use App\Shared\Exceptions\HttpException;
use PDO;
use PHPUnit\Framework\TestCase;

final class InventoryServiceTest extends TestCase
{
    public function testAdjustStockRejectsNegativeResult(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('inTransaction')->willReturn(true);

        $repo = $this->createMock(InventoryRepository::class);
        $repo->method('db')->willReturn($pdo);
        $repo->method('lockProduct')->with(5)->willReturn([
            'id'            => 5,
            'name'          => 'Croissant',
            'stock_on_hand' => 3,
            'minimum_stock' => 2,
            'is_active'     => 1,
        ]);

        $outbox = $this->createMock(OutboxRepository::class);
        $pub = $this->createMock(OutboxPublisher::class);
        $audit = new AuditService($this->createMock(AuditRepository::class));

        $service = new InventoryService($repo, $outbox, $pub, $audit);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Stok akhir tidak boleh negatif.');
        $service->adjustStock(1, 5, 'ADJUSTMENT_OUT', -5, 'Rusak');
    }

    public function testAdjustStockRejectsWrongSignForMovementType(): void
    {
        $service = new InventoryService(
            $this->createMock(InventoryRepository::class),
            $this->createMock(OutboxRepository::class),
            $this->createMock(OutboxPublisher::class),
            new AuditService($this->createMock(AuditRepository::class))
        );

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('RESTOCK harus bernilai positif.');
        $service->adjustStock(1, 5, 'RESTOCK', -2, 'Salah tanda');
    }

    public function testAdjustStockRejectsCuttingBelowActiveReservations(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('inTransaction')->willReturn(true);

        $repo = $this->createMock(InventoryRepository::class);
        $repo->method('db')->willReturn($pdo);
        $repo->method('lockProduct')->with(5)->willReturn([
            'id'            => 5,
            'name'          => 'Croissant',
            'stock_on_hand' => 5,
            'reserved_qty'  => 4,
            'minimum_stock' => 2,
            'is_active'     => 1,
        ]);

        $service = new InventoryService(
            $repo,
            $this->createMock(OutboxRepository::class),
            $this->createMock(OutboxPublisher::class),
            new AuditService($this->createMock(AuditRepository::class))
        );

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Stok tidak boleh kurang dari jumlah reservasi QRIS aktif (4).');
        $service->adjustStock(1, 5, 'ADJUSTMENT_OUT', -3, 'Rusak');
    }
}
