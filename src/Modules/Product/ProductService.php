<?php

declare(strict_types=1);

namespace App\Modules\Product;

use App\Core\Pagination;
use App\Core\Validator;
use App\Modules\Audit\AuditService;
use App\Shared\Exceptions\HttpException;

final class ProductService
{
    public function __construct(
        private readonly ProductRepository $repo,
        private readonly CategoryRepository $categories,
        private readonly AuditService $audit
    ) {
    }

    public function list(?string $search = null, ?int $categoryId = null, bool $onlyActive = false, ?int $page = null, ?int $limit = null): array
    {
        $pg = Pagination::resolve($page, $limit, 24, 200);
        $res = $this->repo->paginate($search, $categoryId, $onlyActive, $pg['limit'], $pg['offset']);
        return Pagination::envelope($res['items'], $res['total'], $pg['page'], $pg['limit']);
    }

    public function find(int $id): array
    {
        $product = $this->repo->findById($id);
        if ($product === null) {
            throw new HttpException(404, 'PRODUCT_NOT_FOUND', 'Produk tidak ditemukan.');
        }
        return $product;
    }

    public function create(int $actorId, array $data): array
    {
        Validator::nonNegativeNumber($data['selling_price'], 'selling_price');
        Validator::nonNegativeNumber($data['cost_price'], 'cost_price');

        if ($this->categories->findById((int) $data['category_id']) === null) {
            throw new HttpException(422, 'INVALID_CATEGORY', 'Kategori tidak ditemukan.');
        }
        if ($this->repo->skuExists((string) $data['sku'])) {
            throw new HttpException(409, 'DUPLICATE_SKU', 'SKU produk sudah digunakan.');
        }

        $id = $this->repo->create($data);
        $this->audit->log($actorId, 'PRODUCT_CREATED', 'PRODUCT', $id, [
            'sku'           => $data['sku'],
            'selling_price' => $data['selling_price'],
            'cost_price'    => $data['cost_price'],
        ]);

        return $this->find($id);
    }

    public function update(int $actorId, int $id, array $data): array
    {
        $this->find($id);
        Validator::nonNegativeNumber($data['selling_price'], 'selling_price');
        Validator::nonNegativeNumber($data['cost_price'], 'cost_price');

        if ($this->categories->findById((int) $data['category_id']) === null) {
            throw new HttpException(422, 'INVALID_CATEGORY', 'Kategori tidak ditemukan.');
        }
        if ($this->repo->skuExists((string) $data['sku'], $id)) {
            throw new HttpException(409, 'DUPLICATE_SKU', 'SKU produk sudah digunakan.');
        }

        $this->repo->update($id, $data);
        $this->audit->log($actorId, 'PRODUCT_UPDATED', 'PRODUCT', $id, [
            'selling_price' => $data['selling_price'],
            'cost_price'    => $data['cost_price'],
        ]);

        return $this->find($id);
    }

    public function deactivate(int $actorId, int $id): array
    {
        $this->find($id);
        $this->repo->deactivate($id);
        $this->audit->log($actorId, 'PRODUCT_DEACTIVATED', 'PRODUCT', $id);
        return $this->find($id);
    }
}
