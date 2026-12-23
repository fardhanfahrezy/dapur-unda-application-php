<?php

declare(strict_types=1);

namespace App\Modules\Audit;

use App\Core\Request;
use App\Core\Response;

final class AuditController
{
    public function __construct(private readonly AuditService $service)
    {
    }

    public function index(Request $request): void
    {
        $limit = (int) $request->query('limit', 100);
        $offset = (int) $request->query('offset', 0);
        $entityType = $request->query('entity_type');
        $search = $request->query('search');
        $rows = $this->service->list(
            $limit,
            $offset,
            is_string($entityType) ? $entityType : null,
            is_string($search) ? $search : null
        );
        Response::ok('Daftar audit log berhasil diambil.', $rows);
    }
}
