<?php

declare(strict_types=1);

namespace App\Modules\Outbox;

use App\Core\LoggerFactory;

class OutboxPublisher
{
    private readonly string $publishUrl;
    private readonly string $sharedSecret;

    public function __construct(
        private readonly OutboxRepository $repo,
        ?string $publishUrl = null,
        ?string $sharedSecret = null
    ) {
        $this->publishUrl = $publishUrl ?? (string) ($_ENV['REALTIME_PUBLISH_URL'] ?? 'http://127.0.0.1:8081/publish');
        $this->sharedSecret = $sharedSecret ?? (string) ($_ENV['REALTIME_SHARED_SECRET'] ?? '');
    }

    /**
     * Dispatch pending outbox events to Node.js WebSocket server.
     * Failures are logged and retried without failing the already-committed business transaction.
     */
    public function flush(int $limit = 20): int
    {
        if ($this->sharedSecret === '') {
            LoggerFactory::get()->error('Outbox publish skipped: REALTIME_SHARED_SECRET is not configured');
            return 0;
        }

        $pdo = $this->repo->db();
        $pdo->beginTransaction();
        $published = 0;
        try {
            $events = $this->repo->fetchPending($limit);
            foreach ($events as $event) {
                $body = json_encode([
                    'event_id'       => (int) $event['id'],
                    'event_type'     => $event['event_type'],
                    'aggregate_type' => $event['aggregate_type'],
                    'aggregate_id'   => (int) $event['aggregate_id'],
                    'payload'        => json_decode((string) $event['payload'], true) ?? [],
                    'created_at'     => $event['created_at'],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                $ok = $this->postJson((string) $body);
                if ($ok) {
                    $this->repo->markPublished((int) $event['id']);
                    $published++;
                } else {
                    $this->repo->markRetryOrFailed((int) $event['id']);
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            LoggerFactory::get()->warning('Outbox flush failed', ['error' => $e->getMessage()]);
        }

        return $published;
    }

    protected function postJson(string $jsonBody): bool
    {
        if (!function_exists('curl_init')) {
            return false;
        }

        $ch = curl_init($this->publishUrl);
        if ($ch === false) {
            return false;
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $jsonBody,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS     => 1000,
            CURLOPT_CONNECTTIMEOUT_MS => 500,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-Realtime-Secret: ' . $this->sharedSecret,
            ],
        ]);

        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        unset($ch);

        if ($resp === false || $code < 200 || $code >= 300) {
            LoggerFactory::get()->warning('Outbox publish failed', [
                'http_code' => $code,
                'error'     => $err,
            ]);
            return false;
        }

        return true;
    }
}
