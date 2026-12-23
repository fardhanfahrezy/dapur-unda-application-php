<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\TokenService;
use App\Modules\Auth\AuthRepository;
use App\Shared\Exceptions\HttpException;

final class AuthMiddleware
{
    public function __construct(
        private readonly TokenService $tokens,
        private readonly AuthRepository $authRepo
    ) {
    }

    public function __invoke(Request $request): void
    {
        $token = $request->bearerToken();
        if ($token === null || $token === '') {
            throw new HttpException(401, 'UNAUTHENTICATED', 'Token autentikasi wajib disertakan.');
        }

        $claims = $this->tokens->verify($token);
        $user = $this->authRepo->findById((int) ($claims['sub'] ?? 0));
        if ($user === null || !(bool) $user['is_active']) {
            throw new HttpException(403, 'ACCOUNT_INACTIVE', 'Akun tidak aktif. Hubungi Admin.');
        }

        $claims['role'] = (string) $user['role'];
        $request->setUser($claims);
    }
}
