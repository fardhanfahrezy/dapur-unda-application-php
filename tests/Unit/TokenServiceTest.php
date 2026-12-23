<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\TokenService;
use App\Shared\Exceptions\HttpException;
use PHPUnit\Framework\TestCase;

final class TokenServiceTest extends TestCase
{
    public function testIssueAndVerifyValidToken(): void
    {
        $service = new TokenService('test-secret-key-123456', 3600);
        $token = $service->issue([
            'id'       => 1,
            'username' => 'admin',
            'name'     => 'Administrator',
            'role'     => 'ADMIN',
        ]);

        $claims = $service->verify($token);
        $this->assertSame(1, $claims['sub']);
        $this->assertSame('admin', $claims['username']);
        $this->assertSame('ADMIN', $claims['role']);
    }

    public function testTamperedTokenThrowsUnauthorized(): void
    {
        $service = new TokenService('test-secret-key-123456', 3600);
        $token = $service->issue(['id' => 2, 'username' => 'kasir1', 'name' => 'Kasir', 'role' => 'CASHIER']);

        $this->expectException(HttpException::class);
        $service->verify($token . 'tamper');
    }
}
