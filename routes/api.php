<?php

declare(strict_types=1);

use App\Core\Database;
use App\Core\Response;
use App\Core\Router;
use App\Core\TokenService;
use App\Middleware\AuthMiddleware;
use App\Middleware\RoleMiddleware;
use App\Modules\Audit\AuditController;
use App\Modules\Audit\AuditRepository;
use App\Modules\Audit\AuditService;
use App\Modules\Auth\AuthController;
use App\Modules\Auth\AuthRepository;
use App\Modules\Auth\AuthService;
use App\Modules\Expense\ExpenseController;
use App\Modules\Expense\ExpenseRepository;
use App\Modules\Expense\ExpenseService;
use App\Modules\Inventory\InventoryController;
use App\Modules\Inventory\InventoryRepository;
use App\Modules\Inventory\InventoryService;
use App\Modules\Outbox\OutboxPublisher;
use App\Modules\Outbox\OutboxRepository;
use App\Modules\Payment\MidtransGateway;
use App\Modules\Payment\PaymentController;
use App\Modules\Payment\PaymentRepository;
use App\Modules\Payment\PaymentService;
use App\Modules\Product\CategoryController;
use App\Modules\Product\CategoryRepository;
use App\Modules\Product\CategoryService;
use App\Modules\Product\ProductController;
use App\Modules\Product\ProductRepository;
use App\Modules\Product\ProductService;
use App\Modules\Report\ReportController;
use App\Modules\Report\ReportRepository;
use App\Modules\Report\ReportService;
use App\Modules\Sales\SalesController;
use App\Modules\Sales\SalesRepository;
use App\Modules\Sales\SalesService;
use App\Modules\User\UserController;
use App\Modules\User\UserRepository;
use App\Modules\User\UserService;

return static function (Router $router): void {
    $pdo = Database::connection();
    $tokens = new TokenService();
    $authRepo = new AuthRepository($pdo);
    $authMw = new AuthMiddleware($tokens, $authRepo);
    $adminOnly = [$authMw, new RoleMiddleware(['ADMIN'])];
    $authAny = [$authMw, new RoleMiddleware(['ADMIN', 'CASHIER'])];

    $auditService = new AuditService(new AuditRepository($pdo));
    $outboxRepo = new OutboxRepository($pdo);
    $outboxPublisher = new OutboxPublisher($outboxRepo);

    $authCtrl = new AuthController(new AuthService($authRepo, $tokens, $auditService), $auditService);
    $userCtrl = new UserController(new UserService(new UserRepository($pdo), $auditService));
    $catRepo = new CategoryRepository($pdo);
    $catCtrl = new CategoryController(new CategoryService($catRepo, $auditService));
    $prodCtrl = new ProductController(new ProductService(new ProductRepository($pdo), $catRepo, $auditService));
    $invService = new InventoryService(new InventoryRepository($pdo), $outboxRepo, $outboxPublisher, $auditService);
    $invCtrl = new InventoryController($invService);
    $salesCtrl = new SalesController(new SalesService(new SalesRepository($pdo), $outboxRepo, $outboxPublisher, $auditService));
    $payService = new PaymentService(new PaymentRepository($pdo), new MidtransGateway(), $outboxRepo, $outboxPublisher, $auditService);
    $payCtrl = new PaymentController($payService);
    $expCtrl = new ExpenseController(new ExpenseService(new ExpenseRepository($pdo), $auditService));
    $repService = new ReportService(new ReportRepository($pdo));
    $repCtrl = new ReportController($repService);
    $auditCtrl = new AuditController($auditService);

    $router->add('GET', '/api/v1/health', static fn() => Response::ok('POS Bakery API OK', ['status' => 'healthy']));

    // Auth
    $router->add('POST', '/api/v1/auth/login', [$authCtrl, 'login']);
    $router->add('POST', '/api/v1/auth/logout', [$authCtrl, 'logout'], $authAny);
    $router->add('GET', '/api/v1/auth/me', [$authCtrl, 'me'], $authAny);

    // Users (Admin)
    $router->add('GET', '/api/v1/users', [$userCtrl, 'index'], $adminOnly);
    $router->add('POST', '/api/v1/users', [$userCtrl, 'store'], $adminOnly);
    $router->add('PUT', '/api/v1/users/{id}', [$userCtrl, 'update'], $adminOnly);
    $router->add('PATCH', '/api/v1/users/{id}/status', [$userCtrl, 'updateStatus'], $adminOnly);

    // Categories & Products
    $router->add('GET', '/api/v1/categories', [$catCtrl, 'index'], $authAny);
    $router->add('POST', '/api/v1/categories', [$catCtrl, 'store'], $adminOnly);
    $router->add('GET', '/api/v1/products', [$prodCtrl, 'index'], $authAny);
    $router->add('GET', '/api/v1/products/{id}', [$prodCtrl, 'show'], $authAny);
    $router->add('POST', '/api/v1/products', [$prodCtrl, 'store'], $adminOnly);
    $router->add('PUT', '/api/v1/products/{id}', [$prodCtrl, 'update'], $adminOnly);
    $router->add('DELETE', '/api/v1/products/{id}', [$prodCtrl, 'destroy'], $adminOnly);

    // Inventory
    $router->add('GET', '/api/v1/inventory', [$invCtrl, 'index'], $authAny);
    $router->add('POST', '/api/v1/inventory/adjustments', [$invCtrl, 'adjust'], $adminOnly);
    $router->add('GET', '/api/v1/inventory/movements', [$invCtrl, 'movements'], $adminOnly);

    // Sales
    $router->add('POST', '/api/v1/sales', [$salesCtrl, 'store'], $authAny);
    $router->add('GET', '/api/v1/sales', [$salesCtrl, 'index'], $adminOnly);
    $router->add('GET', '/api/v1/sales/my', [$salesCtrl, 'mySales'], $authAny);
    $router->add('GET', '/api/v1/sales/{id}', [$salesCtrl, 'show'], $authAny);
    $router->add('GET', '/api/v1/sales/{id}/receipt.pdf', [$salesCtrl, 'receiptPdf'], $authAny);

    // Payments
    $router->add('POST', '/api/v1/payments/cash', [$payCtrl, 'payCash'], $authAny);
    $router->add('POST', '/api/v1/payments/qris', [$payCtrl, 'createQris'], $authAny);
    $router->add('GET', '/api/v1/payments/{id}/status', [$payCtrl, 'status'], $authAny);

    // Expenses (Admin)
    $router->add('GET', '/api/v1/expenses', [$expCtrl, 'index'], $adminOnly);
    $router->add('POST', '/api/v1/expenses', [$expCtrl, 'store'], $adminOnly);
    $router->add('PUT', '/api/v1/expenses/{id}', [$expCtrl, 'update'], $adminOnly);
    $router->add('DELETE', '/api/v1/expenses/{id}', [$expCtrl, 'destroy'], $adminOnly);

    // Dashboard, Reports, Audit
    $router->add('GET', '/api/v1/dashboard/summary', [$repCtrl, 'dashboard'], $adminOnly);
    $router->add('GET', '/api/v1/reports/sales', [$repCtrl, 'sales'], $adminOnly);
    $router->add('GET', '/api/v1/reports/products', [$repCtrl, 'products'], $adminOnly);
    $router->add('GET', '/api/v1/reports/expenses', [$repCtrl, 'expenses'], $adminOnly);
    $router->add('GET', '/api/v1/reports/export.xlsx', [$repCtrl, 'exportExcel'], $adminOnly);
    $router->add('GET', '/api/v1/audit-logs', [$auditCtrl, 'index'], $adminOnly);
};
