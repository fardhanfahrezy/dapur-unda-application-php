<?php

declare(strict_types=1);

namespace App\Modules\Product;

use App\Modules\Audit\AuditService;
use App\Shared\Exceptions\HttpException;

final class CategoryService
{
    public function __construct(
        private readonly CategoryRepository $repo,
        private readonly AuditService $audit
    ) {
    }

    public function list(): array
    {
        return $this->repo->all();
    }

    public function create(int $actorId, string $name, ?string $description): array
    {
        if ($this->repo->nameExists($name)) {
            throw new HttpException(409, 'DUPLICATE_CATEGORY', 'Nama kategori sudah ada.');
        }

        $id = $this->repo->create($name, $description);
        $this->audit->log($actorId, 'CATEGORY_CREATED', 'CATEGORY', $id, ['name' => $name]);

        return $this->repo->findById($id) ?? [];
    }
}
