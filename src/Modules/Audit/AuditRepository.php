<?php

declare(strict_types=1);

namespace App\Modules\Audit;

use PDO;

class AuditRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function record(int $userId, string $action, string $entityType, ?int $entityId = null, array $details = []): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details) VALUES (:user_id, :action, :entity_type, :entity_id, :details)'
        );
        $stmt->execute([
            ':user_id'     => $userId,
            ':action'      => $action,
            ':entity_type' => $entityType,
            ':entity_id'   => $entityId,
            ':details'     => json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    public function list(int $limit = 100, int $offset = 0, ?string $entityType = null, ?string $search = null): array
    {
        $sql = 'SELECT a.id, a.user_id, u.username, a.action, a.entity_type, a.entity_id, a.details, a.created_at
                FROM audit_logs a
                JOIN users u ON u.id = a.user_id
                WHERE 1=1';
        $params = [];
        if ($entityType !== null && $entityType !== '') {
            $sql .= ' AND a.entity_type = :entity_type';
            $params[':entity_type'] = $entityType;
        }
        if ($search !== null && $search !== '') {
            $like = '%' . $search . '%';
            $sql .= ' AND (u.username LIKE :search_a OR a.action LIKE :search_b OR a.entity_type LIKE :search_c)';
            $params[':search_a'] = $like;
            $params[':search_b'] = $like;
            $params[':search_c'] = $like;
        }
        $sql .= ' ORDER BY a.id DESC LIMIT :limit OFFSET :offset';

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
