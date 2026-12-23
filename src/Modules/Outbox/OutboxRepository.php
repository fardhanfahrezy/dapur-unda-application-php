<?php

declare(strict_types=1);

namespace App\Modules\Outbox;

use PDO;

class OutboxRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function db(): PDO
    {
        return $this->db;
    }

    public function enqueue(string $eventType, string $aggregateType, int $aggregateId, array $payload): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO outbox_events (event_type, aggregate_type, aggregate_id, payload, status)
             VALUES (:event_type, :aggregate_type, :aggregate_id, :payload, 'PENDING')"
        );
        $stmt->execute([
            ':event_type'     => $eventType,
            ':aggregate_type' => $aggregateType,
            ':aggregate_id'   => $aggregateId,
            ':payload'        => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function fetchPending(int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, event_type, aggregate_type, aggregate_id, payload, retry_count, created_at
             FROM outbox_events
             WHERE status = 'PENDING'
             ORDER BY id ASC
             LIMIT :limit
             FOR UPDATE SKIP LOCKED"
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function markPublished(int $id): void
    {
        $stmt = $this->db->prepare(
            "UPDATE outbox_events SET status = 'PUBLISHED', published_at = NOW() WHERE id = :id"
        );
        $stmt->execute([':id' => $id]);
    }

    public function markRetryOrFailed(int $id, int $maxRetries = 5): void
    {
        $stmt = $this->db->prepare(
            "UPDATE outbox_events
             SET retry_count = retry_count + 1,
                 status = CASE WHEN retry_count + 1 >= :max_retries THEN 'FAILED' ELSE 'PENDING' END
             WHERE id = :id"
        );
        $stmt->execute([':id' => $id, ':max_retries' => $maxRetries]);
    }
}
