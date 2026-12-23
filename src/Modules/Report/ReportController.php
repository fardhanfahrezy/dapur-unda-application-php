<?php

declare(strict_types=1);

namespace App\Modules\Report;

use App\Core\Request;
use App\Core\Response;

final class ReportController
{
    public function __construct(private readonly ReportService $service)
    {
    }

    public function dashboard(Request $request): void
    {
        $from = $request->query('from');
        $to = $request->query('to');
        Response::ok('Ringkasan dashboard berhasil diambil.', $this->service->dashboardSummary(
            is_string($from) ? $from : null,
            is_string($to) ? $to : null
        ));
    }

    public function sales(Request $request): void
    {
        $from = $request->query('from');
        $to = $request->query('to');
        Response::ok('Laporan penjualan berhasil diambil.', $this->service->salesReport(
            is_string($from) ? $from : null,
            is_string($to) ? $to : null
        ));
    }

    public function products(Request $request): void
    {
        $from = $request->query('from');
        $to = $request->query('to');
        Response::ok('Laporan produk berhasil diambil.', $this->service->productReport(
            is_string($from) ? $from : null,
            is_string($to) ? $to : null
        ));
    }

    public function expenses(Request $request): void
    {
        $from = $request->query('from');
        $to = $request->query('to');
        Response::ok('Laporan pengeluaran berhasil diambil.', $this->service->expenseReport(
            is_string($from) ? $from : null,
            is_string($to) ? $to : null
        ));
    }

    public function exportExcel(Request $request): void
    {
        $from = $request->query('from');
        $to = $request->query('to');
        $xlsx = $this->service->exportExcel(
            is_string($from) ? $from : null,
            is_string($to) ? $to : null
        );
        Response::binary(
            $xlsx,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'laporan-pos-bakery.xlsx'
        );
    }
}
