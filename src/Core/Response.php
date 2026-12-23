<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    public static function json(int $status, bool $success, string $message, mixed $data = null, array $errors = []): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');

        $payload = [
            'success' => $success,
            'message' => $message,
        ];

        if ($data !== null) {
            $payload['data'] = $data;
        }
        if ($errors !== []) {
            $payload['errors'] = $errors;
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function ok(string $message, mixed $data = null): void
    {
        self::json(200, true, $message, $data);
    }

    public static function created(string $message, mixed $data = null): void
    {
        self::json(201, true, $message, $data);
    }

    public static function binary(string $content, string $contentType, string $filename): void
    {
        http_response_code(200);
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($content));
        echo $content;
    }
}
