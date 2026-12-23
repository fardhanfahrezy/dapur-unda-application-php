<?php

declare(strict_types=1);

namespace App\Modules\User;

use App\Modules\Audit\AuditService;
use App\Shared\Exceptions\HttpException;

final class UserService
{
    public function __construct(
        private readonly UserRepository $repo,
        private readonly AuditService $audit
    ) {
    }

    public function list(): array
    {
        return $this->repo->all();
    }

    public function create(int $actorId, int $roleId, string $name, string $username, string $password): array
    {
        if (!$this->repo->roleExists($roleId)) {
            throw new HttpException(422, 'INVALID_ROLE', 'Role tidak valid.');
        }
        if (strlen($password) < 6) {
            throw new HttpException(422, 'WEAK_PASSWORD', 'Password minimal 6 karakter.');
        }
        if ($this->repo->usernameExists($username)) {
            throw new HttpException(409, 'DUPLICATE_USERNAME', 'Username sudah digunakan.');
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $id = $this->repo->create($roleId, $name, $username, $hash);
        $this->audit->log($actorId, 'USER_CREATED', 'USER', $id, ['username' => $username, 'role_id' => $roleId]);

        return $this->repo->findById($id) ?? [];
    }

    public function update(int $actorId, int $id, int $roleId, string $name): array
    {
        $existing = $this->repo->findById($id);
        if ($existing === null) {
            throw new HttpException(404, 'USER_NOT_FOUND', 'Pengguna tidak ditemukan.');
        }
        if (!$this->repo->roleExists($roleId)) {
            throw new HttpException(422, 'INVALID_ROLE', 'Role tidak valid.');
        }
        if ($actorId === $id && (int) $existing['role_id'] !== $roleId) {
            throw new HttpException(422, 'SELF_ROLE_CHANGE_FORBIDDEN', 'Admin tidak dapat mengubah role akunnya sendiri.');
        }

        $this->repo->update($id, $roleId, $name);
        $this->audit->log($actorId, 'USER_UPDATED', 'USER', $id, ['role_id' => $roleId]);

        return $this->repo->findById($id) ?? [];
    }

    public function setStatus(int $actorId, int $id, bool $isActive): array
    {
        if ($this->repo->findById($id) === null) {
            throw new HttpException(404, 'USER_NOT_FOUND', 'Pengguna tidak ditemukan.');
        }
        if ($actorId === $id && !$isActive) {
            throw new HttpException(422, 'SELF_DEACTIVATE_FORBIDDEN', 'Admin tidak dapat menonaktifkan akunnya sendiri.');
        }

        $this->repo->setActive($id, $isActive);
        $this->audit->log($actorId, 'USER_STATUS_CHANGED', 'USER', $id, ['is_active' => $isActive]);

        return $this->repo->findById($id) ?? [];
    }
}
