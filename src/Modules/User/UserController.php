<?php

declare(strict_types=1);

namespace App\Modules\User;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

final class UserController
{
    public function __construct(private readonly UserService $service)
    {
    }

    public function index(): void
    {
        Response::ok('Daftar pengguna berhasil diambil.', $this->service->list());
    }

    public function store(Request $request): void
    {
        $body = $request->all();
        Validator::requireFields($body, ['role_id', 'name', 'username', 'password']);

        $actorId = (int) ($request->user()['sub'] ?? 0);
        $user = $this->service->create(
            $actorId,
            (int) $body['role_id'],
            (string) $body['name'],
            (string) $body['username'],
            (string) $body['password']
        );
        Response::created('Pengguna berhasil dibuat.', $user);
    }

    public function update(Request $request, array $params): void
    {
        $body = $request->all();
        Validator::requireFields($body, ['role_id', 'name']);

        $actorId = (int) ($request->user()['sub'] ?? 0);
        $user = $this->service->update($actorId, (int) $params['id'], (int) $body['role_id'], (string) $body['name']);
        Response::ok('Pengguna berhasil diperbarui.', $user);
    }

    public function updateStatus(Request $request, array $params): void
    {
        $body = $request->all();
        if (!array_key_exists('is_active', $body)) {
            Validator::requireFields($body, ['is_active']);
        }

        $actorId = (int) ($request->user()['sub'] ?? 0);
        $user = $this->service->setStatus($actorId, (int) $params['id'], (bool) $body['is_active']);
        Response::ok('Status pengguna berhasil diperbarui.', $user);
    }
}
