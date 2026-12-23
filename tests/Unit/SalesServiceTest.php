<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Audit\AuditRepository;
use App\Modules\Audit\AuditService;
use App\Modules\Outbox\OutboxPublisher;
use App\Modules\Outbox\OutboxRepository;
use App\Modules\Sales\SalesRepository;
use App\Modules\Sales\SalesService;
use App\Shared\Exceptions\HttpException;
use PDO;
use PHPUnit\Framework\TestCase;

final class SalesServiceTest extends TestCase
{
    public function testCreateSaleRejectsEmptyCart(): void
    {
        $repo = $this->createMock(SalesRepository::class);
        $outbox = $this->createMock(OutboxRepository::class);
        $pub = $this->createMock(OutboxPublisher::class);
        $audit = new AuditService($this->createMock(AuditRepository::class));

        $service = new SalesService($repo, $outbox, $pub, $audit);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Keranjang transaksi tidak boleh kosong.');
        $service->createSale(2, []);
    }

    public function testCreateSaleRejectsInsufficientStockConsideringActiveReservations(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('inTransaction')->willReturn(true);

        $repo = $this->createMock(SalesRepository::class);
        $repo->method('db')->willReturn($pdo);
        $repo->method('lockProductForSale')->with(10)->willReturn([
            'id'            => 10,
            'sku'           => 'SKU-1',
            'name'          => 'Roti Keju',
            'selling_price' => '15000.00',
            'cost_price'    => '8000.00',
            'stock_on_hand' => 5,
            'reserved_qty'  => 4,
            'minimum_stock' => 2,
            'is_active'     => 1,
        ]);

        $outbox = $this->createMock(OutboxRepository::class);
        $pub = $this->createMock(OutboxPublisher::class);
        $audit = new AuditService($this->createMock(AuditRepository::class));

        $service = new SalesService($repo, $outbox, $pub, $audit);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Stok produk Roti Keju tidak mencukupi (tersedia: 1).');
        $service->createSale(2, [['product_id' => 10, 'quantity' => 2]]);
    }

    public function testCreateSaleSumsDuplicateProductIdsBeforeCheckingStock(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('inTransaction')->willReturn(true);

        $repo = $this->createMock(SalesRepository::class);
        $repo->method('db')->willReturn($pdo);
        $repo->expects($this->once())->method('lockProductForSale')->with(10)->willReturn([
            'id'            => 10,
            'sku'           => 'SKU-1',
            'name'          => 'Roti Keju',
            'selling_price' => '15000.00',
            'cost_price'    => '8000.00',
            'stock_on_hand' => 5,
            'reserved_qty'  => 0,
            'minimum_stock' => 2,
            'is_active'     => 1,
        ]);

        $service = new SalesService(
            $repo,
            $this->createMock(OutboxRepository::class),
            $this->createMock(OutboxPublisher::class),
            new AuditService($this->createMock(AuditRepository::class))
        );

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Stok produk Roti Keju tidak mencukupi (tersedia: 5).');
        $service->createSale(2, [
            ['product_id' => 10, 'quantity' => 3],
            ['product_id' => 10, 'quantity' => 3],
        ]);
    }

    public function testGenerateReceiptPdfRejectsNonCompletedTransaction(): void
    {
        $repo = $this->createMock(SalesRepository::class);
        $repo->method('findById')->with(50)->willReturn([
            'id'         => 50,
            'cashier_id' => 2,
            'status'     => 'PENDING',
            'details'    => [],
        ]);

        $service = new SalesService(
            $repo,
            $this->createMock(OutboxRepository::class),
            $this->createMock(OutboxPublisher::class),
            new AuditService($this->createMock(AuditRepository::class))
        );

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Bukti transaksi PDF hanya tersedia untuk transaksi berstatus COMPLETED.');
        $service->generateReceiptPdf(50, 2, 'CASHIER');
    }
}
