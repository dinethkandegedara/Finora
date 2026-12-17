<?php

declare(strict_types=1);

namespace App\Domains\Reports\Services;

use App\Domains\Assets\Services\NetWorthEngineService;
use App\Domains\Identity\Models\User;
use App\Domains\Reports\DTOs\ReportFilterDto;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class FinancialRatiosEngineService
{
    public function __construct(
        private readonly IncomeExpenseReportService $incomeExpenseService,
        private readonly NetWorthEngineService $netWorthEngine,
        private readonly ComparativeAnalyticsService $comparativeService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function compute(User $user, ReportFilterDto $filter): array
    {
        $statement = $this->incomeExpenseService->incomeStatement($user, $filter);
        $nw = $this->netWorthEngine->calculateCurrent($user);
        $recurring = $this->comparativeService->recurringObligations($user, $filter);

        $income = BigDecimal::of((string) $statement['summary']['total_income']);
        $expenses = BigDecimal::of((string) $statement['summary']['total_expenses']);
        $savingsRate = BigDecimal::of((string) $statement['summary']['savings_rate_pct']);

        $totalAssets = BigDecimal::of((string) ($nw['total_assets'] ?? '0'));
        $totalLiabilities = BigDecimal::of((string) ($nw['total_liabilities'] ?? '0'));
        $liquidNetWorth = BigDecimal::of((string) ($nw['liquid_net_worth'] ?? '0'));
        $recurringOutflow = BigDecimal::of((string) ($recurring['total_recurring_outflow'] ?? '0'));

        $debtToAsset = $totalAssets->isGreaterThan(0)
            ? $totalLiabilities->dividedBy($totalAssets, 4, RoundingMode::HalfUp)->multipliedBy(100)->toScale(2, RoundingMode::HalfUp)
            : BigDecimal::zero()->toScale(2);

        $liquidRunway = $expenses->isGreaterThan(0) && $liquidNetWorth->isGreaterThan(0)
            ? $liquidNetWorth->dividedBy($expenses, 2, RoundingMode::HalfUp)
            : BigDecimal::zero()->toScale(2);

        $fixedObligationRatio = $income->isGreaterThan(0)
            ? $recurringOutflow->dividedBy($income, 4, RoundingMode::HalfUp)->multipliedBy(100)->toScale(2, RoundingMode::HalfUp)
            : BigDecimal::zero()->toScale(2);

        // Deterministic composite score (0-100)
        $score = 50;
        if ($savingsRate->isGreaterThanOrEqualTo(20)) {
            $score += 20;
        } elseif ($savingsRate->isGreaterThan(0)) {
            $score += 10;
        } else {
            $score -= 10;
        }

        if ($debtToAsset->isLessThanOrEqualTo(30)) {
            $score += 15;
        } elseif ($debtToAsset->isGreaterThan(60)) {
            $score -= 15;
        }

        if ($liquidRunway->isGreaterThanOrEqualTo(6)) {
            $score += 15;
        } elseif ($liquidRunway->isGreaterThanOrEqualTo(3)) {
            $score += 8;
        }

        $score = max(0, min(100, $score));
        $band = match (true) {
            $score >= 80 => 'strong',
            $score >= 60 => 'stable',
            $score >= 40 => 'watch',
            default => 'critical',
        };

        return [
            'meta' => $filter->toMetaArray(),
            'health_score' => $score,
            'health_band' => $band,
            'ratios' => [
                'savings_rate_pct' => $savingsRate->toScale(2, RoundingMode::HalfUp)->__toString(),
                'debt_to_asset_ratio_pct' => $debtToAsset->__toString(),
                'liquid_runway_months' => $liquidRunway->__toString(),
                'fixed_obligation_ratio_pct' => $fixedObligationRatio->__toString(),
            ],
        ];
    }
}
