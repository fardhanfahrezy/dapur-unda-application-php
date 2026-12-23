<?php

declare(strict_types=1);

namespace App\Modules\Audit;

class AuditService
{
    public function __construct(private readonly AuditRepository $repo)
    {
    }

    public function log(int $userId, string $action, string $entityType, ?int $entityId = null, array $details = []): void
    {
        $this->repo->record($userId, $action, $entityType, $entityId, $details);
    }

    public function list(int $limit = 100, int $offset = 0, ?string $entityType = null, ?string $search = null): array
    {
        $safeLimit = max(1, min(500, $limit));
        $safeOffset = max(0, $offset);
        return $this->repo->list($safeLimit, $safeOffset, $entityType, $search);
    }
}
