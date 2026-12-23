<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\TokenService;
use App\Modules\Audit\AuditRepository;
use App\Modules\Audit\AuditService;
use App\Modules\Auth\AuthRepository;
use App\Modules\Auth\AuthService;
use App\Shared\Exceptions\HttpException;
use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase
{
    public function testLoginRejectsInactiveAccount(): void
    {
        $repo = $this->createMock(AuthRepository::class);
        $repo->method('findByUsername')->with('kasir_off')->willReturn([
            'id'            => 10,
            'username'      => 'kasir_off',
            'name'          => 'Kasir Nonaktif',
            'role'          => 'CASHIER',
            'password_hash' => password_hash('secret123', PASSWORD_BCRYPT),
            'is_active'     => 0,
        ]);

        $tokens = new TokenService('test-secret-123456', 3600);
        $audit = new AuditService($this->createMock(AuditRepository::class));
        $service = new AuthService($repo, $tokens, $audit);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Akun tidak aktif. Hubungi Admin.');
        $service->login('kasir_off', 'secret123');
    }

    public function testLoginRejectsWrongPassword(): void
    {
        $repo = $this->createMock(AuthRepository::class);
        $repo->method('findByUsername')->with('admin')->willReturn([
            'id'            => 1,
            'username'      => 'admin',
            'name'          => 'Admin',
            'role'          => 'ADMIN',
            'password_hash' => password_hash('correct-pass', PASSWORD_BCRYPT),
            'is_active'     => 1,
        ]);

        $tokens = new TokenService('test-secret-123456', 3600);
        $audit = new AuditService($this->createMock(AuditRepository::class));
        $service = new AuthService($repo, $tokens, $audit);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Username atau password salah.');
        $service->login('admin', 'wrong-pass');
    }
}
