<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Audit\AuditRepository;
use App\Modules\Audit\AuditService;
use App\Modules\Outbox\OutboxPublisher;
use App\Modules\Outbox\OutboxRepository;
use App\Modules\Payment\PaymentGatewayInterface;
use App\Modules\Payment\PaymentRepository;
use App\Modules\Payment\PaymentService;
use App\Shared\Exceptions\HttpException;
use PDO;
use PHPUnit\Framework\TestCase;

final class PaymentServiceTest extends TestCase
{
    public function testPayCashIdempotencyReturnsExistingPayment(): void
    {
        $repo = $this->createMock(PaymentRepository::class);
        $repo->method('findEventByIdempotencyKey')->with('idem-123')->willReturn([
            'id'             => 10,
            'payment_id'     => 99,
            'transaction_id' => 55,
            'payment_method' => 'CASH',
            'status'         => 'PAID',
            'amount'         => '40000.00',
        ]);
        $repo->method('findPaymentById')->with(99)->willReturn([
            'id'             => 99,
            'transaction_id' => 55,
            'payment_method' => 'CASH',
            'status'         => 'PAID',
            'amount'         => '40000.00',
        ]);

        $gw = $this->createMock(PaymentGatewayInterface::class);
        $outbox = $this->createMock(OutboxRepository::class);
        $pub = $this->createMock(OutboxPublisher::class);
        $audit = new AuditService($this->createMock(AuditRepository::class));

        $service = new PaymentService($repo, $gw, $outbox, $pub, $audit);
        $result = $service->payCash(1, 55, 50000.0, 'idem-123');

        $this->assertSame(99, $result['id']);
        $this->assertSame('PAID', $result['status']);
    }

    public function testPayCashRejectsInsufficientAmount(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('inTransaction')->willReturn(true);

        $repo = $this->createMock(PaymentRepository::class);
        $repo->method('findEventByIdempotencyKey')->willReturn(null);
        $repo->method('db')->willReturn($pdo);
        $repo->method('lockTransaction')->with(55)->willReturn([
            'id'             => 55,
            'invoice_number' => 'INV-1',
            'cashier_id'     => 2,
            'total_amount'   => '40000.00',
            'status'         => 'PENDING',
        ]);

        $gw = $this->createMock(PaymentGatewayInterface::class);
        $outbox = $this->createMock(OutboxRepository::class);
        $pub = $this->createMock(OutboxPublisher::class);
        $audit = new AuditService($this->createMock(AuditRepository::class));

        $service = new PaymentService($repo, $gw, $outbox, $pub, $audit);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Jumlah uang tunai kurang dari total transaksi.');
        $service->payCash(2, 55, 20000.0, 'idem-low');
    }

    public function testPollQrisRejectsAmountMismatch(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('inTransaction')->willReturn(true);

        $repo = $this->createMock(PaymentRepository::class);
        $repo->method('db')->willReturn($pdo);
        $repo->method('findPaymentById')->with(77)->willReturn([
            'id'                => 77,
            'transaction_id'    => 88,
            'payment_method'    => 'QRIS',
            'provider_order_id' => 'ORD-77',
            'amount'            => '40000.00',
            'status'            => 'PENDING',
        ]);
        $repo->method('lockPayment')->with(77)->willReturn([
            'id'                => 77,
            'transaction_id'    => 88,
            'payment_method'    => 'QRIS',
            'provider_order_id' => 'ORD-77',
            'amount'            => '40000.00',
            'status'            => 'PENDING',
        ]);

        $gw = $this->createMock(PaymentGatewayInterface::class);
        $gw->method('getPaymentStatus')->with('ORD-77')->willReturn([
            'transaction_status' => 'settlement',
            'transaction_id'     => 'MID-999',
            'gross_amount'       => '10000.00',
            'raw'                => [],
        ]);

        $outbox = $this->createMock(OutboxRepository::class);
        $pub = $this->createMock(OutboxPublisher::class);
        $audit = new AuditService($this->createMock(AuditRepository::class));

        $service = new PaymentService($repo, $gw, $outbox, $pub, $audit);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Nominal pembayaran dari Midtrans tidak sesuai.');
        $service->pollQrisStatus(2, 77);
    }

    public function testPayCashRejectsDifferentCashier(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('inTransaction')->willReturn(true);

        $repo = $this->createMock(PaymentRepository::class);
        $repo->method('findEventByIdempotencyKey')->willReturn(null);
        $repo->method('db')->willReturn($pdo);
        $repo->method('lockTransaction')->with(55)->willReturn([
            'id'             => 55,
            'invoice_number' => 'INV-1',
            'cashier_id'     => 2,
            'total_amount'   => '40000.00',
            'status'         => 'PENDING',
        ]);

        $service = new PaymentService(
            $repo,
            $this->createMock(PaymentGatewayInterface::class),
            $this->createMock(OutboxRepository::class),
            $this->createMock(OutboxPublisher::class),
            new AuditService($this->createMock(AuditRepository::class))
        );

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Kasir hanya dapat memproses transaksi miliknya sendiri.');
        $service->payCash(9, 55, 50000.0, 'idem-other', 'CASHIER');
    }

    public function testCreateQrisRejectsOversellAfterGatewayCall(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('inTransaction')->willReturn(true);

        $repo = $this->createMock(PaymentRepository::class);
        $repo->method('db')->willReturn($pdo);
        $repo->method('findEventByIdempotencyKey')->willReturn(null);
        $repo->method('findExpiredPendingQrisIds')->willReturn([]);
        $repo->method('findPendingPaymentByTransaction')->willReturn(null);
        $repo->method('lockTransaction')->with(60)->willReturn([
            'id'             => 60,
            'invoice_number' => 'INV-60',
            'cashier_id'     => 2,
            'total_amount'   => '20000.00',
            'status'         => 'PENDING',
        ]);
        $repo->method('getTransactionDetails')->with(60)->willReturn([
            ['id' => 601, 'product_id' => 10, 'quantity' => 1],
        ]);
        // First lock sees 1 available; second lock (after Midtrans call) sees 0 available.
        $repo->method('lockProduct')->with(10)->willReturnOnConsecutiveCalls(
            ['id' => 10, 'name' => 'Croissant', 'stock_on_hand' => 1, 'minimum_stock' => 1, 'reserved_qty' => 0],
            ['id' => 10, 'name' => 'Croissant', 'stock_on_hand' => 1, 'minimum_stock' => 1, 'reserved_qty' => 1]
        );
        $repo->expects($this->never())->method('createReservation');

        $gw = $this->createMock(PaymentGatewayInterface::class);
        $gw->method('createPayment')->willReturn([
            'snap_token'   => 'qr-str',
            'redirect_url' => 'https://example.test/qr.png',
        ]);

        $service = new PaymentService(
            $repo,
            $gw,
            $this->createMock(OutboxRepository::class),
            $this->createMock(OutboxPublisher::class),
            new AuditService($this->createMock(AuditRepository::class))
        );

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Stok tersedia tidak lagi mencukupi saat menyimpan reservasi QRIS.');
        $service->createQris(2, 60, 'idem-qris-race', 'CASHIER');
    }

    public function testPollQrisRejectsDifferentCashier(): void
    {
        $repo = $this->createMock(PaymentRepository::class);
        $repo->method('findPaymentById')->with(77)->willReturn([
            'id'                => 77,
            'transaction_id'    => 88,
            'cashier_id'        => 2,
            'payment_method'    => 'QRIS',
            'provider_order_id' => 'ORD-77',
            'amount'            => '40000.00',
            'status'            => 'PENDING',
        ]);

        $service = new PaymentService(
            $repo,
            $this->createMock(PaymentGatewayInterface::class),
            $this->createMock(OutboxRepository::class),
            $this->createMock(OutboxPublisher::class),
            new AuditService($this->createMock(AuditRepository::class))
        );

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Kasir hanya dapat memproses transaksi miliknya sendiri.');
        $service->pollQrisStatus(9, 77, 'CASHIER');
    }

    public function testPollQrisExpiredReleasesReservationAndCancelsTransaction(): void
    {
        $pdo = $this->createMock(PDO::class);
        $repo = $this->createMock(PaymentRepository::class);
        $repo->method('db')->willReturn($pdo);
        $repo->method('findPaymentById')->with(78)->willReturn([
            'id'                => 78,
            'transaction_id'    => 89,
            'cashier_id'        => 2,
            'payment_method'    => 'QRIS',
            'provider_order_id' => 'ORD-78',
            'amount'            => '25000.00',
            'status'            => 'PENDING',
        ]);
        $repo->method('lockPayment')->with(78)->willReturn([
            'id'                => 78,
            'transaction_id'    => 89,
            'payment_method'    => 'QRIS',
            'provider_order_id' => 'ORD-78',
            'amount'            => '25000.00',
            'status'            => 'PENDING',
        ]);
        $repo->expects($this->once())->method('updateReservationsForTransaction')->with(89, 'EXPIRED');
        $repo->expects($this->once())->method('updatePaymentStatus')->with(78, 'EXPIRED', 'MID-78');
        $repo->expects($this->once())->method('updateTransactionStatus')->with(89, 'CANCELLED');

        $gw = $this->createMock(PaymentGatewayInterface::class);
        $gw->method('getPaymentStatus')->with('ORD-78')->willReturn([
            'transaction_status' => 'expire',
            'transaction_id'     => 'MID-78',
            'gross_amount'       => '25000.00',
            'raw'                => ['transaction_status' => 'expire'],
        ]);

        $service = new PaymentService(
            $repo,
            $gw,
            $this->createMock(OutboxRepository::class),
            $this->createMock(OutboxPublisher::class),
            new AuditService($this->createMock(AuditRepository::class))
        );

        $service->pollQrisStatus(2, 78, 'CASHIER');
    }

    public function testPollQrisRejectsOrderIdMismatch(): void
    {
        $repo = $this->createMock(PaymentRepository::class);
        $repo->method('findPaymentById')->with(79)->willReturn([
            'id'                => 79,
            'transaction_id'    => 90,
            'cashier_id'        => 2,
            'payment_method'    => 'QRIS',
            'provider_order_id' => 'ORD-EXPECTED',
            'amount'            => '30000.00',
            'status'            => 'PENDING',
        ]);

        $gw = $this->createMock(PaymentGatewayInterface::class);
        $gw->method('getPaymentStatus')->with('ORD-EXPECTED')->willReturn([
            'order_id'           => 'ORD-OTHER',
            'transaction_status' => 'settlement',
            'transaction_id'     => 'MID-79',
            'gross_amount'       => '30000.00',
            'raw'                => [],
        ]);

        $service = new PaymentService(
            $repo,
            $gw,
            $this->createMock(OutboxRepository::class),
            $this->createMock(OutboxPublisher::class),
            new AuditService($this->createMock(AuditRepository::class))
        );

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Order ID pembayaran dari Midtrans tidak sesuai.');
        $service->pollQrisStatus(2, 79, 'CASHIER');
    }

    public function testPollQrisRejectsUnknownMidtransStatus(): void
    {
        $repo = $this->createMock(PaymentRepository::class);
        $repo->method('findPaymentById')->with(80)->willReturn([
            'id'                => 80,
            'transaction_id'    => 91,
            'cashier_id'        => 2,
            'payment_method'    => 'QRIS',
            'provider_order_id' => 'ORD-80',
            'amount'            => '30000.00',
            'status'            => 'PENDING',
        ]);

        $gw = $this->createMock(PaymentGatewayInterface::class);
        $gw->method('getPaymentStatus')->with('ORD-80')->willReturn([
            'order_id'           => 'ORD-80',
            'transaction_status' => 'bogus_status',
            'transaction_id'     => 'MID-80',
            'gross_amount'       => '30000.00',
            'raw'                => [],
        ]);

        $service = new PaymentService(
            $repo,
            $gw,
            $this->createMock(OutboxRepository::class),
            $this->createMock(OutboxPublisher::class),
            new AuditService($this->createMock(AuditRepository::class))
        );

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Status pembayaran Midtrans tidak dikenali: bogus_status');
        $service->pollQrisStatus(2, 80, 'CASHIER');
    }
}
