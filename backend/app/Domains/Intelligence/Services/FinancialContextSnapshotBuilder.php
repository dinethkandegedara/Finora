<?php

declare(strict_types=1);

namespace App\Domains\Intelligence\Services;

use App\Domains\Assets\Services\NetWorthEngineService;
use App\Domains\Identity\Models\User;
use App\Domains\Reports\Services\FinancialRatiosEngineService;
use App\Domains\Reports\Services\IncomeExpenseReportService;
use App\Domains\Reports\Services\PortfolioReportsService;
use App\Domains\Reports\Services\ReportFilterResolver;

class FinancialContextSnapshotBuilder
{
    public function __construct(
        private readonly ReportFilterResolver $filterResolver,
        private readonly IncomeExpenseReportService $incomeExpenseService,
        private readonly NetWorthEngineService $netWorthEngine,
        private readonly FinancialRatiosEngineService $ratiosEngine,
        private readonly PortfolioReportsService $portfolioReports,
    ) {}

    /**
     * Authoritative, strictly non-PII financial context snapshot computed by PHP BigDecimal engines.
     *
     * @return array<string, mixed>
     */
    public function build(User $user, string $preset = 'this_month'): array
    {
        $filter = $this->filterResolver->resolve($user, ['preset' => $preset]);
        $income = $this->incomeExpenseService->incomeStatement($user, $filter);
        $nw = $this->netWorthEngine->calculateCurrent($user);
        $ratios = $this->ratiosEngine->compute($user, $filter);
        $debt = $this->portfolioReports->debtReport($user, $filter);

        return [
            'currency_code' => $filter->currencyCode,
            'period' => [
                'from' => $filter->dateFrom->format('Y-m-d'),
                'to' => $filter->dateTo->format('Y-m-d'),
                'preset' => $filter->preset->value,
            ],
            'total_income' => $income['summary']['total_income'],
            'total_expenses' => $income['summary']['total_expenses'],
            'net_surplus' => $income['summary']['net_surplus'],
            'savings_rate_pct' => $income['summary']['savings_rate_pct'],
            'net_worth' => (string) ($nw['net_worth'] ?? '0.00'),
            'liquid_net_worth' => (string) ($nw['liquid_net_worth'] ?? '0.00'),
            'total_assets' => (string) ($nw['total_assets'] ?? '0.00'),
            'total_liabilities' => (string) ($nw['total_liabilities'] ?? '0.00'),
            'health_score' => $ratios['health_score'],
            'health_band' => $ratios['health_band'],
            'ratios' => $ratios['ratios'],
            'gold_pawn_count' => $debt['summary']['gold_pawn_count'],
            'gold_pawn_principal' => $debt['summary']['gold_pawn_principal'],
            'top_expense_categories' => array_slice($income['expenses_by_category'], 0, 5),
        ];
    }
}
