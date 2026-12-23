<?php

declare(strict_types=1);

namespace App\Core;

use App\Shared\Exceptions\HttpException;

final class TokenService
{
    private readonly string $secret;
    private readonly int $ttlSeconds;

    public function __construct(?string $secret = null, ?int $ttlSeconds = null)
    {
        $resolved = $secret ?? (string) ($_ENV['AUTH_SECRET'] ?? '');
        if ($resolved === '') {
            throw new \RuntimeException('AUTH_SECRET wajib dikonfigurasi pada environment.');
        }
        $this->secret = $resolved;
        $this->ttlSeconds = $ttlSeconds ?? (int) ($_ENV['AUTH_TTL_SECONDS'] ?? 43200);
    }

    public function issue(array $user): string
    {
        $now = time();
        $payload = [
            'sub'      => (int) $user['id'],
            'username' => (string) $user['username'],
            'name'     => (string) $user['name'],
            'role'     => (string) $user['role'],
            'iat'      => $now,
            'exp'      => $now + $this->ttlSeconds,
        ];

        $headerB64  = self::b64Encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $payloadB64 = self::b64Encode(json_encode($payload, JSON_THROW_ON_ERROR));
        $sig        = hash_hmac('sha256', $headerB64 . '.' . $payloadB64, $this->secret, true);

        return $headerB64 . '.' . $payloadB64 . '.' . self::b64Encode($sig);
    }

    public function verify(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new HttpException(401, 'INVALID_TOKEN', 'Token autentikasi tidak valid.');
        }

        [$headerB64, $payloadB64, $sigB64] = $parts;
        $expectedSig = self::b64Encode(hash_hmac('sha256', $headerB64 . '.' . $payloadB64, $this->secret, true));

        if (!hash_equals($expectedSig, $sigB64)) {
            throw new HttpException(401, 'INVALID_TOKEN', 'Signature token tidak valid.');
        }

        $payload = json_decode(self::b64Decode($payloadB64), true);
        if (!is_array($payload) || ($payload['exp'] ?? 0) < time()) {
            throw new HttpException(401, 'TOKEN_EXPIRED', 'Sesi telah kedaluwarsa. Silakan login kembali.');
        }

        return $payload;
    }

    private static function b64Encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function b64Decode(string $data): string
    {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        return base64_decode(strtr($data, '-_', '+/')) ?: '';
    }
}
