<?php

declare(strict_types=1);

namespace App\Modules\Auth;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Modules\Audit\AuditService;

final class AuthController
{
    public function __construct(
        private readonly AuthService $service,
        private readonly AuditService $audit
    ) {
    }

    public function login(Request $request): void
    {
        $body = $request->all();
        Validator::requireFields($body, ['username', 'password']);

        $result = $this->service->login((string) $body['username'], (string) $body['password']);
        Response::ok('Login berhasil.', $result);
    }

    public function logout(Request $request): void
    {
        $user = $request->user();
        if ($user !== null) {
            $this->audit->log((int) $user['sub'], 'LOGOUT', 'USER', (int) $user['sub']);
        }
        Response::ok('Logout berhasil.');
    }

    public function me(Request $request): void
    {
        $user = $request->user();
        $profile = $this->service->me((int) ($user['sub'] ?? 0));
        Response::ok('Profil pengguna aktif.', $profile);
    }
}
