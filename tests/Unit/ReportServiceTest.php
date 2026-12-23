<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Report\ReportRepository;
use App\Modules\Report\ReportService;
use PHPUnit\Framework\TestCase;

final class ReportServiceTest extends TestCase
{
    public function testDashboardSummaryReturnsExpectedProfitFigures(): void
    {
        $repo = $this->createMock(ReportRepository::class);
        $repo->method('dashboardSummary')->with('2026-12-01', '2026-12-12')->willReturn([
            'period_from'        => '2026-12-01',
            'period_to'          => '2026-12-12',
            'total_transactions' => 10,
            'revenue'            => 500000.0,
            'cogs'               => 250000.0,
            'gross_profit'       => 250000.0,
            'total_expenses'     => 50000.0,
            'net_profit'         => 200000.0,
        ]);

        $service = new ReportService($repo);
        $summary = $service->dashboardSummary('2026-12-01', '2026-12-12');

        $this->assertSame(250000.0, $summary['gross_profit']);
        $this->assertSame(200000.0, $summary['net_profit']);
    }
}
