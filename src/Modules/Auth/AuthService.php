<?php

declare(strict_types=1);

namespace App\Modules\Auth;

use App\Core\TokenService;
use App\Modules\Audit\AuditService;
use App\Shared\Exceptions\HttpException;

final class AuthService
{
    public function __construct(
        private readonly AuthRepository $repo,
        private readonly TokenService $tokens,
        private readonly AuditService $audit
    ) {
    }

    public function login(string $username, string $password): array
    {
        $user = $this->repo->findByUsername($username);
        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            throw new HttpException(401, 'INVALID_CREDENTIALS', 'Username atau password salah.');
        }

        if (!(bool) $user['is_active']) {
            throw new HttpException(403, 'ACCOUNT_INACTIVE', 'Akun tidak aktif. Hubungi Admin.');
        }

        $token = $this->tokens->issue($user);
        $this->audit->log((int) $user['id'], 'LOGIN_SUCCESS', 'USER', (int) $user['id'], [
            'username' => $user['username'],
            'role'     => $user['role'],
        ]);

        return [
            'token' => $token,
            'user'  => [
                'id'       => (int) $user['id'],
                'name'     => $user['name'],
                'username' => $user['username'],
                'role'     => $user['role'],
            ],
        ];
    }

    public function me(int $userId): array
    {
        $user = $this->repo->findById($userId);
        if ($user === null) {
            throw new HttpException(404, 'USER_NOT_FOUND', 'Pengguna tidak ditemukan.');
        }
        return $user;
    }
}
