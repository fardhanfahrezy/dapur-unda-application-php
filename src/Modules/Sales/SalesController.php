<?php

declare(strict_types=1);

namespace App\Modules\Sales;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

final class SalesController
{
    public function __construct(private readonly SalesService $service)
    {
    }

    public function store(Request $request): void
    {
        $body = $request->all();
        Validator::requireFields($body, ['items']);

        $user = $request->user() ?? [];
        $tx = $this->service->createSale(
            (int) ($user['sub'] ?? 0),
            is_array($body['items']) ? $body['items'] : [],
            isset($body['notes']) ? (string) $body['notes'] : null
        );
        Response::created('Transaksi berhasil dibuat.', $tx);
    }

    public function index(Request $request): void
    {
        $status = $request->query('status');
        $search = $request->query('search');
        $page = $request->query('page');
        $limit = $request->query('limit');
        $from = $request->query('from');
        $to = $request->query('to');
        Response::ok('Daftar transaksi berhasil diambil.', $this->service->listAll(
            is_string($status) ? $status : null,
            is_string($search) ? $search : null,
            $page !== null ? (int) $page : null,
            $limit !== null ? (int) $limit : null,
            is_string($from) ? $from : null,
            is_string($to) ? $to : null
        ));
    }

    public function mySales(Request $request): void
    {
        $user = $request->user() ?? [];
        $status = $request->query('status');
        $search = $request->query('search');
        $page = $request->query('page');
        $limit = $request->query('limit');
        $from = $request->query('from');
        $to = $request->query('to');
        Response::ok('Daftar transaksi kasir berhasil diambil.', $this->service->listMine(
            (int) ($user['sub'] ?? 0),
            is_string($status) ? $status : null,
            is_string($search) ? $search : null,
            $page !== null ? (int) $page : null,
            $limit !== null ? (int) $limit : null,
            is_string($from) ? $from : null,
            is_string($to) ? $to : null
        ));
    }

    public function show(Request $request, array $params): void
    {
        $user = $request->user() ?? [];
        $tx = $this->service->findForUser((int) $params['id'], (int) ($user['sub'] ?? 0), (string) ($user['role'] ?? ''));
        Response::ok('Detail transaksi berhasil diambil.', $tx);
    }

    public function receiptPdf(Request $request, array $params): void
    {
        $user = $request->user() ?? [];
        $pdf = $this->service->generateReceiptPdf((int) $params['id'], (int) ($user['sub'] ?? 0), (string) ($user['role'] ?? ''));
        Response::binary($pdf, 'application/pdf', 'receipt-' . $params['id'] . '.pdf');
    }
}
