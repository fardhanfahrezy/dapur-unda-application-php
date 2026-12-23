<?php

declare(strict_types=1);

namespace App\Modules\Report;

use App\Core\Validator;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class ReportService
{
    public function __construct(private readonly ReportRepository $repo)
    {
    }

    public function dashboardSummary(?string $from = null, ?string $to = null): array
    {
        [$f, $t] = $this->resolvePeriod($from, $to);
        return $this->repo->dashboardSummary($f, $t);
    }

    public function salesReport(?string $from = null, ?string $to = null): array
    {
        [$f, $t] = $this->resolvePeriod($from, $to);
        return $this->repo->salesByDate($f, $t);
    }

    public function productReport(?string $from = null, ?string $to = null): array
    {
        [$f, $t] = $this->resolvePeriod($from, $to);
        return $this->repo->salesByProduct($f, $t);
    }

    public function expenseReport(?string $from = null, ?string $to = null): array
    {
        [$f, $t] = $this->resolvePeriod($from, $to);
        return $this->repo->expensesSummary($f, $t);
    }

    public function exportExcel(?string $from = null, ?string $to = null): string
    {
        [$f, $t] = $this->resolvePeriod($from, $to);
        $summary = $this->repo->dashboardSummary($f, $t);
        $sales = $this->repo->salesByDate($f, $t);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Laporan POS Bakery');

        $sheet->setCellValue('A1', 'Laporan Keuangan POS Bakery');
        $sheet->setCellValue('A2', "Periode: {$f} s/d {$t}");

        $sheet->setCellValue('A4', 'Ringkasan');
        $sheet->setCellValue('A5', 'Total Transaksi');
        $sheet->setCellValue('B5', $summary['total_transactions']);
        $sheet->setCellValue('A6', 'Omzet (Revenue)');
        $sheet->setCellValue('B6', $summary['revenue']);
        $sheet->setCellValue('A7', 'HPP (COGS)');
        $sheet->setCellValue('B7', $summary['cogs']);
        $sheet->setCellValue('A8', 'Laba Kotor');
        $sheet->setCellValue('B8', $summary['gross_profit']);
        $sheet->setCellValue('A9', 'Pengeluaran Operasional');
        $sheet->setCellValue('B9', $summary['total_expenses']);
        $sheet->setCellValue('A10', 'Laba Bersih');
        $sheet->setCellValue('B10', $summary['net_profit']);

        $sheet->setCellValue('A12', 'Tanggal');
        $sheet->setCellValue('B12', 'Jumlah Transaksi');
        $sheet->setCellValue('C12', 'Total Penjualan');

        $rowNum = 13;
        foreach ($sales as $row) {
            $sheet->setCellValue('A' . $rowNum, $row['sale_date']);
            $sheet->setCellValue('B' . $rowNum, (int) $row['transaction_count']);
            $sheet->setCellValue('C' . $rowNum, (float) $row['total_revenue']);
            $rowNum++;
        }

        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');
        return (string) ob_get_clean();
    }

    /** @return array{0: string, 1: string} */
    private function resolvePeriod(?string $from, ?string $to): array
    {
        $f = ($from !== null && $from !== '') ? Validator::dateYmd($from, 'from') : date('Y-m-01');
        $t = ($to !== null && $to !== '') ? Validator::dateYmd($to, 'to') : date('Y-m-d');
        return [$f, $t];
    }
}
