<?php

declare(strict_types=1);

namespace App\Modules\Expense;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

final class ExpenseController
{
    public function __construct(private readonly ExpenseService $service)
    {
    }

    public function index(Request $request): void
    {
        $from = $request->query('from');
        $to = $request->query('to');
        Response::ok('Daftar pengeluaran berhasil diambil.', $this->service->list(
            is_string($from) ? $from : null,
            is_string($to) ? $to : null
        ));
    }

    public function store(Request $request): void
    {
        $body = $request->all();
        Validator::requireFields($body, ['expense_category', 'description', 'amount', 'expense_date']);
        $actorId = (int) ($request->user()['sub'] ?? 0);
        Response::created('Pengeluaran berhasil dicatat.', $this->service->create($actorId, $body));
    }

    public function update(Request $request, array $params): void
    {
        $body = $request->all();
        Validator::requireFields($body, ['expense_category', 'description', 'amount', 'expense_date']);
        $actorId = (int) ($request->user()['sub'] ?? 0);
        Response::ok('Pengeluaran berhasil diperbarui.', $this->service->update($actorId, (int) $params['id'], $body));
    }

    public function destroy(Request $request, array $params): void
    {
        $actorId = (int) ($request->user()['sub'] ?? 0);
        $this->service->delete($actorId, (int) $params['id']);
        Response::ok('Pengeluaran berhasil dihapus.');
    }
}
