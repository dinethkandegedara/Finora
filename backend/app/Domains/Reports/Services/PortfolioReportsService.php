<?php

declare(strict_types=1);

namespace App\Domains\Reports\Services;

use App\Domains\Assets\Models\Asset;
use App\Domains\Budgets\Models\Budget;
use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Enums\LiabilityType;
use App\Domains\Liabilities\Models\DebtReceivable;
use App\Domains\Liabilities\Models\Liability;
use App\Domains\Reports\DTOs\ReportFilterDto;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class PortfolioReportsService
{
    /**
     * @return array<string, mixed>
     */
    public function debtReport(User $user, ReportFilterDto $filter): array
    {
        $liabilities = Liability::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->get();

        $totalPrincipal = BigDecimal::zero();
        $totalAccrued = BigDecimal::zero();
        $pawnTotal = BigDecimal::zero();
        $pawnCount = 0;

        foreach ($liabilities as $l) {
            $p = BigDecimal::of((string) $l->principal_outstanding);
            $a = BigDecimal::of((string) $l->accrued_interest_unpaid);
            $totalPrincipal = $totalPrincipal->plus($p);
            $totalAccrued = $totalAccrued->plus($a);
            if ($l->liability_type === LiabilityType::GoldPawn) {
                $pawnTotal = $pawnTotal->plus($p);
                $pawnCount++;
            }
        }

        $receivables = DebtReceivable::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->get();

        $totalReceivables = BigDecimal::zero();
        foreach ($receivables as $r) {
            $totalReceivables = $totalReceivables->plus(BigDecimal::of((string) $r->principal_outstanding));
        }

        return [
            'meta' => $filter->toMetaArray(),
            'summary' => [
                'active_count' => $liabilities->count(),
                'total_principal_outstanding' => $totalPrincipal->toScale(2, RoundingMode::HalfUp)->__toString(),
                'total_accrued_interest' => $totalAccrued->toScale(2, RoundingMode::HalfUp)->__toString(),
                'gold_pawn_count' => $pawnCount,
                'gold_pawn_principal' => $pawnTotal->toScale(2, RoundingMode::HalfUp)->__toString(),
                'money_lent_outstanding' => $totalReceivables->toScale(2, RoundingMode::HalfUp)->__toString(),
            ],
            'liabilities' => $liabilities->map(static fn (Liability $l): array => [
                'id' => $l->id,
                'name' => $l->name,
                'liability_type' => $l->liability_type->value,
                'lender_name' => $l->lender_name,
                'principal_outstanding' => $l->principal_outstanding,
                'interest_rate' => $l->interest_rate,
                'maturity_date' => $l->maturity_date?->format('Y-m-d'),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function assetReport(User $user, ReportFilterDto $filter): array
    {
        $assets = Asset::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->get();

        $totalCost = BigDecimal::zero();
        $totalValuation = BigDecimal::zero();
        $liquidValuation = BigDecimal::zero();

        foreach ($assets as $a) {
            $cost = BigDecimal::of((string) $a->acquisition_cost);
            $val = BigDecimal::of((string) $a->current_valuation);
            $totalCost = $totalCost->plus($cost);
            $totalValuation = $totalValuation->plus($val);
            if ($a->is_liquid) {
                $liquidValuation = $liquidValuation->plus($val);
            }
        }

        return [
            'meta' => $filter->toMetaArray(),
            'summary' => [
                'asset_count' => $assets->count(),
                'total_acquisition_cost' => $totalCost->toScale(2, RoundingMode::HalfUp)->__toString(),
                'total_current_valuation' => $totalValuation->toScale(2, RoundingMode::HalfUp)->__toString(),
                'liquid_valuation' => $liquidValuation->toScale(2, RoundingMode::HalfUp)->__toString(),
                'unrealized_gain_loss' => $totalValuation->minus($totalCost)->toScale(2, RoundingMode::HalfUp)->__toString(),
            ],
            'assets' => $assets->map(static fn (Asset $a): array => [
                'id' => $a->id,
                'name' => $a->name,
                'asset_type' => $a->asset_type->value,
                'acquisition_cost' => $a->acquisition_cost,
                'current_valuation' => $a->current_valuation,
                'is_liquid' => $a->is_liquid,
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function budgetPerformance(User $user, ReportFilterDto $filter): array
    {
        $budgets = Budget::query()
            ->withoutTenantScope()
            ->with('periods')
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->get();

        return [
            'meta' => $filter->toMetaArray(),
            'budgets' => $budgets->map(static fn (Budget $b): array => [
                'id' => $b->id,
                'name' => $b->name,
                'methodology' => $b->methodology->value,
                'cadence' => $b->cadence->value,
                'periods_count' => $b->periods->count(),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function goalProgress(User $user, ReportFilterDto $filter): array
    {
        $goals = FinancialGoal::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->get();

        $totalTarget = BigDecimal::zero();
        $totalCurrent = BigDecimal::zero();

        foreach ($goals as $g) {
            $totalTarget = $totalTarget->plus(BigDecimal::of((string) $g->target_amount));
            $totalCurrent = $totalCurrent->plus(BigDecimal::of((string) $g->current_amount));
        }

        $overallPct = $totalTarget->isGreaterThan(0)
            ? $totalCurrent->dividedBy($totalTarget, 4, RoundingMode::HalfUp)->multipliedBy(100)->toScale(2, RoundingMode::HalfUp)->__toString()
            : '0.00';

        return [
            'meta' => $filter->toMetaArray(),
            'summary' => [
                'active_goals' => $goals->count(),
                'total_target' => $totalTarget->toScale(2, RoundingMode::HalfUp)->__toString(),
                'total_current' => $totalCurrent->toScale(2, RoundingMode::HalfUp)->__toString(),
                'overall_completion_pct' => $overallPct,
            ],
            'goals' => $goals->map(static fn (FinancialGoal $g): array => [
                'id' => $g->id,
                'name' => $g->name,
                'goal_type' => $g->goal_type->value,
                'target_amount' => $g->target_amount,
                'current_amount' => $g->current_amount,
                'target_date' => $g->target_date?->format('Y-m-d'),
            ])->values()->all(),
        ];
    }
}
