<?php

declare(strict_types=1);

namespace App\Modules\Report;

use PDO;

class ReportRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function dashboardSummary(string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(DISTINCT t.id) AS total_transactions,
                    COALESCE(SUM(td.subtotal), 0) AS revenue,
                    COALESCE(SUM(td.quantity * td.cost_price_snapshot), 0) AS cogs
             FROM transactions t
             JOIN transaction_details td ON td.transaction_id = t.id
             WHERE t.status = 'COMPLETED'
               AND t.transaction_date >= :from_dt
               AND t.transaction_date <= :to_dt"
        );
        $stmt->execute([':from_dt' => $from . ' 00:00:00', ':to_dt' => $to . ' 23:59:59']);
        $sales = $stmt->fetch() ?: ['total_transactions' => 0, 'revenue' => 0, 'cogs' => 0];

        $expStmt = $this->db->prepare(
            'SELECT COALESCE(SUM(amount), 0) AS total_expenses
             FROM expenses
             WHERE expense_date >= :from_d AND expense_date <= :to_d'
        );
        $expStmt->execute([':from_d' => $from, ':to_d' => $to]);
        $expenses = (float) $expStmt->fetchColumn();

        $revenue = (float) $sales['revenue'];
        $cogs = (float) $sales['cogs'];
        $grossProfit = round($revenue - $cogs, 2);
        $netProfit = round($grossProfit - $expenses, 2);

        return [
            'period_from'        => $from,
            'period_to'          => $to,
            'total_transactions' => (int) $sales['total_transactions'],
            'revenue'            => round($revenue, 2),
            'cogs'               => round($cogs, 2),
            'gross_profit'       => $grossProfit,
            'total_expenses'     => round($expenses, 2),
            'net_profit'         => $netProfit,
        ];
    }

    public function salesByDate(string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            "SELECT DATE(t.transaction_date) AS sale_date,
                    COUNT(DISTINCT t.id) AS transaction_count,
                    COALESCE(SUM(t.total_amount), 0) AS total_revenue
             FROM transactions t
             WHERE t.status = 'COMPLETED'
               AND t.transaction_date >= :from_dt
               AND t.transaction_date <= :to_dt
             GROUP BY DATE(t.transaction_date)
             ORDER BY sale_date DESC
             LIMIT 366"
        );
        $stmt->execute([':from_dt' => $from . ' 00:00:00', ':to_dt' => $to . ' 23:59:59']);
        return $stmt->fetchAll();
    }

    public function salesByProduct(string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            "SELECT p.id, p.sku, p.name,
                    SUM(td.quantity) AS total_quantity,
                    SUM(td.subtotal) AS total_revenue,
                    SUM(td.quantity * td.cost_price_snapshot) AS total_cogs
             FROM transaction_details td
             JOIN transactions t ON t.id = td.transaction_id
             JOIN products p ON p.id = td.product_id
             WHERE t.status = 'COMPLETED'
               AND t.transaction_date >= :from_dt
               AND t.transaction_date <= :to_dt
             GROUP BY p.id, p.sku, p.name
             ORDER BY total_revenue DESC
             LIMIT 200"
        );
        $stmt->execute([':from_dt' => $from . ' 00:00:00', ':to_dt' => $to . ' 23:59:59']);
        return $stmt->fetchAll();
    }

    public function expensesSummary(string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            'SELECT expense_category, COUNT(*) AS entry_count, SUM(amount) AS total_amount
             FROM expenses
             WHERE expense_date >= :from_d AND expense_date <= :to_d
             GROUP BY expense_category
             ORDER BY total_amount DESC'
        );
        $stmt->execute([':from_d' => $from, ':to_d' => $to]);
        return $stmt->fetchAll();
    }
}
