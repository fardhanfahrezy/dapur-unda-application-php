<?php

declare(strict_types=1);

namespace App\Modules\Product;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

final class CategoryController
{
    public function __construct(private readonly CategoryService $service)
    {
    }

    public function index(): void
    {
        Response::ok('Daftar kategori berhasil diambil.', $this->service->list());
    }

    public function store(Request $request): void
    {
        $body = $request->all();
        Validator::requireFields($body, ['name']);

        $actorId = (int) ($request->user()['sub'] ?? 0);
        $cat = $this->service->create($actorId, (string) $body['name'], $body['description'] ?? null);
        Response::created('Kategori berhasil dibuat.', $cat);
    }
}
