<?php

declare(strict_types=1);

namespace App\Modules\Product;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

final class ProductController
{
    public function __construct(private readonly ProductService $service)
    {
    }

    public function index(Request $request): void
    {
        $search = $request->query('search');
        $cat = $request->query('category_id');
        $onlyActive = $request->query('active') === '1';
        $page = $request->query('page');
        $limit = $request->query('limit');

        $rows = $this->service->list(
            is_string($search) ? $search : null,
            $cat !== null && $cat !== '' ? (int) $cat : null,
            $onlyActive,
            $page !== null ? (int) $page : null,
            $limit !== null ? (int) $limit : null
        );
        if (!$this->isAdmin($request) && isset($rows['items']) && is_array($rows['items'])) {
            foreach ($rows['items'] as &$item) {
                unset($item['cost_price']);
            }
            unset($item);
        }
        Response::ok('Daftar produk berhasil diambil.', $rows);
    }

    public function show(Request $request, array $params): void
    {
        $product = $this->service->find((int) $params['id']);
        if (!$this->isAdmin($request)) {
            unset($product['cost_price']);
        }
        Response::ok('Detail produk berhasil diambil.', $product);
    }

    private function isAdmin(Request $request): bool
    {
        return strtoupper((string) ($request->user()['role'] ?? '')) === 'ADMIN';
    }

    public function store(Request $request): void
    {
        $body = $request->all();
        Validator::requireFields($body, ['category_id', 'sku', 'name', 'selling_price', 'cost_price']);

        $actorId = (int) ($request->user()['sub'] ?? 0);
        $product = $this->service->create($actorId, $body);
        Response::created('Produk berhasil ditambahkan.', $product);
    }

    public function update(Request $request, array $params): void
    {
        $body = $request->all();
        Validator::requireFields($body, ['category_id', 'sku', 'name', 'selling_price', 'cost_price']);

        $actorId = (int) ($request->user()['sub'] ?? 0);
        $product = $this->service->update($actorId, (int) $params['id'], $body);
        Response::ok('Produk berhasil diperbarui.', $product);
    }

    public function destroy(Request $request, array $params): void
    {
        $actorId = (int) ($request->user()['sub'] ?? 0);
        $product = $this->service->deactivate($actorId, (int) $params['id']);
        Response::ok('Produk berhasil dinonaktifkan.', $product);
    }
}
