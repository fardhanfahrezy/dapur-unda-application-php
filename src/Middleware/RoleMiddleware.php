<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Shared\Exceptions\HttpException;

final class RoleMiddleware
{
    /** @param string[] $allowedRoles */
    public function __construct(private readonly array $allowedRoles)
    {
    }

    public function __invoke(Request $request): void
    {
        $user = $request->user();
        $role = strtoupper((string) ($user['role'] ?? ''));

        if (!in_array($role, $this->allowedRoles, true)) {
            throw new HttpException(403, 'FORBIDDEN', 'Anda tidak memiliki hak akses untuk operasi ini.');
        }
    }
}
