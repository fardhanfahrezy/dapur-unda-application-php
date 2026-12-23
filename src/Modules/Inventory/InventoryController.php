<?php

declare(strict_types=1);

namespace App\Modules\Inventory;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

final class InventoryController
{
    public function __construct(private readonly InventoryService $service)
    {
    }

    public function index(Request $request): void
    {
        $page = $request->query('page');
        $limit = $request->query('limit');
        $search = $request->query('search');
        Response::ok('Informasi stok berhasil diambil.', $this->service->overview(
            $page !== null ? (int) $page : null,
            $limit !== null ? (int) $limit : null,
            is_string($search) ? $search : null
        ));
    }

    public function movements(Request $request): void
    {
        $limit = (int) $request->query('limit', 100);
        $productId = $request->query('product_id');
        $rows = $this->service->movements($limit, $productId !== null && $productId !== '' ? (int) $productId : null);
        Response::ok('Riwayat pergerakan stok berhasil diambil.', $rows);
    }

    public function adjust(Request $request): void
    {
        $body = $request->all();
        Validator::requireFields($body, ['product_id', 'movement_type', 'quantity_delta']);

        $actorId = (int) ($request->user()['sub'] ?? 0);
        $result = $this->service->adjustStock(
            $actorId,
            (int) $body['product_id'],
            (string) $body['movement_type'],
            (int) $body['quantity_delta'],
            isset($body['notes']) ? (string) $body['notes'] : null
        );
        Response::created('Penyesuaian stok berhasil disimpan.', $result);
    }
}
