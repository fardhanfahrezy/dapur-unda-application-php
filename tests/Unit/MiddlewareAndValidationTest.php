<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Request;
use App\Core\TokenService;
use App\Core\Validator;
use App\Middleware\AuthMiddleware;
use App\Middleware\RoleMiddleware;
use App\Modules\Audit\AuditRepository;
use App\Modules\Audit\AuditService;
use App\Modules\Auth\AuthRepository;
use App\Modules\Outbox\OutboxPublisher;
use App\Modules\Outbox\OutboxRepository;
use App\Modules\User\UserRepository;
use App\Modules\User\UserService;
use App\Shared\Exceptions\HttpException;
use PHPUnit\Framework\TestCase;

final class MiddlewareAndValidationTest extends TestCase
{
    public function testAuthMiddlewareRejectsInactiveUser(): void
    {
        $tokens = new TokenService('test-secret-123456', 3600);
        $jwt = $tokens->issue(['id' => 7, 'username' => 'kasir7', 'name' => 'Kasir 7', 'role' => 'CASHIER']);

        $authRepo = $this->createMock(AuthRepository::class);
        $authRepo->method('findById')->with(7)->willReturn([
            'id'        => 7,
            'role'      => 'CASHIER',
            'is_active' => 0,
        ]);

        $req = new Request('GET', '/api/v1/products', [], [], ['authorization' => 'Bearer ' . $jwt]);
        $mw = new AuthMiddleware($tokens, $authRepo);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Akun tidak aktif. Hubungi Admin.');
        $mw($req);
    }

    public function testRoleMiddlewareRejectsCashierOnAdminRoute(): void
    {
        $req = new Request('GET', '/api/v1/users', [], [], []);
        $req->setUser(['sub' => 2, 'role' => 'CASHIER']);

        $mw = new RoleMiddleware(['ADMIN']);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Anda tidak memiliki hak akses untuk operasi ini.');
        $mw($req);
    }

    public function testValidatorDateYmdAcceptsValidAndRejectsInvalidDates(): void
    {
        $this->assertSame('2026-12-21', Validator::dateYmd('2026-12-21', 'expense_date'));

        $this->expectException(HttpException::class);
        Validator::dateYmd('2026-02-30', 'expense_date');
    }

    public function testUserServiceRejectsInvalidRoleAndWeakPassword(): void
    {
        $repo = $this->createMock(UserRepository::class);
        $repo->method('roleExists')->willReturnMap([
            [99, false],
            [2, true],
        ]);
        $service = new UserService($repo, new AuditService($this->createMock(AuditRepository::class)));

        try {
            $service->create(1, 99, 'Kasir Baru', 'kasir_x', 'password123');
            $this->fail('Expected invalid role exception');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Password minimal 6 karakter.');
        $service->create(1, 2, 'Kasir Baru', 'kasir_x', '123');
    }

    public function testUserServicePreventsAdminSelfDeactivationAndRoleChange(): void
    {
        $repo = $this->createMock(UserRepository::class);
        $repo->method('findById')->with(1)->willReturn(['id' => 1, 'role_id' => 1, 'name' => 'Admin']);
        $repo->method('roleExists')->with(2)->willReturn(true);
        $service = new UserService($repo, new AuditService($this->createMock(AuditRepository::class)));

        try {
            $service->setStatus(1, 1, false);
            $this->fail('Expected self-deactivate exception');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Admin tidak dapat mengubah role akunnya sendiri.');
        $service->update(1, 1, 2, 'Admin');
    }

    public function testProductControllerHidesCostPriceFromCashier(): void
    {
        $prodRepo = $this->createMock(\App\Modules\Product\ProductRepository::class);
        $prodRepo->method('findById')->with(10)->willReturn([
            'id'            => 10,
            'name'          => 'Croissant',
            'selling_price' => '20000.00',
            'cost_price'    => '9000.00',
        ]);
        $catRepo = $this->createMock(\App\Modules\Product\CategoryRepository::class);
        $prodSvc = new \App\Modules\Product\ProductService(
            $prodRepo,
            $catRepo,
            new AuditService($this->createMock(AuditRepository::class))
        );
        $ctrl = new \App\Modules\Product\ProductController($prodSvc);

        $req = new Request('GET', '/api/v1/products/10', [], [], []);
        $req->setUser(['sub' => 2, 'role' => 'CASHIER']);

        ob_start();
        $ctrl->show($req, ['id' => '10']);
        $json = (string) ob_get_clean();
        $decoded = json_decode($json, true);

        $this->assertTrue($decoded['success']);
        $this->assertArrayNotHasKey('cost_price', $decoded['data']);
    }

    public function testOutboxPublisherSkipsWhenSharedSecretMissing(): void
    {
        $repo = $this->createMock(OutboxRepository::class);
        $repo->expects($this->never())->method('fetchPending');
        $pub = new OutboxPublisher($repo, 'http://127.0.0.1:8081/publish', '');

        $this->assertSame(0, $pub->flush());
    }
}
