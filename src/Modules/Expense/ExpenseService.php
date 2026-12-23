<?php

declare(strict_types=1);

namespace App\Modules\Expense;

use App\Core\Validator;
use App\Modules\Audit\AuditService;
use App\Shared\Exceptions\HttpException;

final class ExpenseService
{
    public function __construct(
        private readonly ExpenseRepository $repo,
        private readonly AuditService $audit
    ) {
    }

    public function list(?string $from = null, ?string $to = null): array
    {
        $f = ($from !== null && $from !== '') ? Validator::dateYmd($from, 'from') : null;
        $t = ($to !== null && $to !== '') ? Validator::dateYmd($to, 'to') : null;
        return $this->repo->all($f, $t);
    }

    public function create(int $actorId, array $data): array
    {
        $amount = Validator::positiveNumber($data['amount'], 'amount');
        $expenseDate = Validator::dateYmd($data['expense_date'], 'expense_date');
        $id = $this->repo->create(
            $actorId,
            (string) $data['expense_category'],
            (string) $data['description'],
            $amount,
            $expenseDate
        );
        $this->audit->log($actorId, 'EXPENSE_CREATED', 'EXPENSE', $id, ['amount' => $amount]);
        return $this->repo->findById($id) ?? [];
    }

    public function update(int $actorId, int $id, array $data): array
    {
        if ($this->repo->findById($id) === null) {
            throw new HttpException(404, 'EXPENSE_NOT_FOUND', 'Pengeluaran tidak ditemukan.');
        }
        $amount = Validator::positiveNumber($data['amount'], 'amount');
        $expenseDate = Validator::dateYmd($data['expense_date'], 'expense_date');
        $this->repo->update($id, (string) $data['expense_category'], (string) $data['description'], $amount, $expenseDate);
        $this->audit->log($actorId, 'EXPENSE_UPDATED', 'EXPENSE', $id, ['amount' => $amount]);
        return $this->repo->findById($id) ?? [];
    }

    public function delete(int $actorId, int $id): void
    {
        if ($this->repo->findById($id) === null) {
            throw new HttpException(404, 'EXPENSE_NOT_FOUND', 'Pengeluaran tidak ditemukan.');
        }
        $this->repo->delete($id);
        $this->audit->log($actorId, 'EXPENSE_DELETED', 'EXPENSE', $id);
    }
}
