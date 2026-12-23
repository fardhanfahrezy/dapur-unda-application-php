<?php

declare(strict_types=1);

namespace App\Modules\Payment;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

final class PaymentController
{
    public function __construct(private readonly PaymentService $service)
    {
    }

    public function payCash(Request $request): void
    {
        $body = $request->all();
        Validator::requireFields($body, ['transaction_id', 'amount_received']);

        $actorId = (int) ($request->user()['sub'] ?? 0);
        $actorRole = (string) ($request->user()['role'] ?? 'CASHIER');
        $idem = (string) ($body['idempotency_key'] ?? $request->header('idempotency-key') ?? uniqid('cash-', true));
        $result = $this->service->payCash(
            $actorId,
            (int) $body['transaction_id'],
            (float) $body['amount_received'],
            $idem,
            $actorRole
        );
        Response::ok('Pembayaran tunai berhasil.', $result);
    }

    public function createQris(Request $request): void
    {
        $body = $request->all();
        Validator::requireFields($body, ['transaction_id']);

        $actorId = (int) ($request->user()['sub'] ?? 0);
        $actorRole = (string) ($request->user()['role'] ?? 'CASHIER');
        $idem = (string) ($body['idempotency_key'] ?? $request->header('idempotency-key') ?? uniqid('qris-', true));
        $result = $this->service->createQris($actorId, (int) $body['transaction_id'], $idem, $actorRole);
        Response::created('Pembayaran QRIS berhasil dibuat.', $result);
    }

    public function status(Request $request, array $params): void
    {
        $actorId = (int) ($request->user()['sub'] ?? 0);
        $actorRole = (string) ($request->user()['role'] ?? 'CASHIER');
        $result = $this->service->pollQrisStatus($actorId, (int) $params['id'], $actorRole);
        Response::ok('Status pembayaran berhasil diperiksa.', $result);
    }
}
