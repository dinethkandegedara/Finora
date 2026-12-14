<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Services;

use App\Domains\Budgets\Enums\AllocationGroup;
use App\Domains\Budgets\Enums\BudgetMethodology;
use App\Domains\Budgets\Models\BudgetPeriod;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Category;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BudgetVarianceService
{
    /**
     * @return array<string, mixed>
     */
    public function calculate(BudgetPeriod $period): array
    {
        $period->loadMissing(['budget', 'allocations.category']);
        $userId = $period->user_id;
        $from = $period->start_date->toDateString();
        $to = $period->end_date->toDateString();

        $expenseCategories = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $userId)
            ->where('domain_type', CategoryDomainType::EXPENSE->value)
            ->get(['id', 'parent_id', 'name', 'ledger_account_id', 'icon_key', 'color_token']);

        $catById = [];
        $childrenByParent = [];
        $ledgerToCatId = [];
        foreach ($expenseCategories as $cat) {
            $catById[$cat->id] = $cat;
            $ledgerToCatId[$cat->ledger_account_id] = $cat->id;
            if ($cat->parent_id !== null) {
                $childrenByParent[$cat->parent_id][] = $cat->id;
            }
        }

        // Net personal spend per category from journal_lines (excludes transfers & SharedExpenseReceivable, deducts refunds)
        /** @var array<int, BigDecimal> $directSpendByCat */
        $directSpendByCat = [];
        if ($ledgerToCatId !== []) {
            $rows = DB::table('journal_lines as jl')
                ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
                ->where('jl.user_id', $userId)
                ->whereIn('jl.ledger_account_id', array_keys($ledgerToCatId))
                ->whereDate('je.entry_date', '>=', $from)
                ->whereDate('je.entry_date', '<=', $to)
                ->groupBy('jl.ledger_account_id')
                ->selectRaw('jl.ledger_account_id, COALESCE(SUM(jl.debit_base_amount - jl.credit_base_amount), 0) as net_spend')
                ->get();

            foreach ($rows as $row) {
                $catId = $ledgerToCatId[(int) $row->ledger_account_id] ?? null;
                if ($catId !== null) {
                    $directSpendByCat[$catId] = BigDecimal::of((string) $row->net_spend)->toScale(4, RoundingMode::HalfUp);
                }
            }
        }

        // Explicitly budgeted category IDs (so parent allocations do NOT double-count explicitly budgeted children!)
        $explicitCatIds = [];
        foreach ($period->allocations as $alloc) {
            if ($alloc->category_id !== null) {
                $explicitCatIds[$alloc->category_id] = true;
            }
        }

        $today = Carbon::today();
        $totalDays = max(1, (int) $period->start_date->diffInDays($period->end_date) + 1);
        if ($today->lt($period->start_date)) {
            $daysElapsed = 0;
            $daysRemaining = $totalDays;
        } elseif ($today->gt($period->end_date)) {
            $daysElapsed = $totalDays;
            $daysRemaining = 1;
        } else {
            $daysElapsed = max(1, (int) $period->start_date->diffInDays($today) + 1);
            $daysRemaining = max(1, (int) $today->diffInDays($period->end_date) + 1);
        }

        $claimedCatIds = [];
        $allocationRows = [];
        $totalPlanned = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $totalRolloverIn = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $totalEffective = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $totalActual = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);

        foreach ($period->allocations as $alloc) {
            $planned = BigDecimal::of($alloc->planned_amount)->toScale(4, RoundingMode::HalfUp);
            $rolloverIn = BigDecimal::of($alloc->rollover_in_amount)->toScale(4, RoundingMode::HalfUp);
            $effective = $planned->plus($rolloverIn)->toScale(4, RoundingMode::HalfUp);

            $actual = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            if ($alloc->category_id !== null) {
                $ownedIds = $this->collectUnclaimedSubtree($alloc->category_id, $childrenByParent, $explicitCatIds);
                foreach ($ownedIds as $cid) {
                    $claimedCatIds[$cid] = true;
                    if (isset($directSpendByCat[$cid])) {
                        $actual = $actual->plus($directSpendByCat[$cid])->toScale(4, RoundingMode::HalfUp);
                    }
                }
            }

            // Floor negative net actual (net refund surplus) at 0 for utilization calculation, keep exact remaining
            $remaining = $effective->minus($actual)->toScale(4, RoundingMode::HalfUp);
            $utilPct = $effective->isPositive()
                ? $actual->dividedBy($effective, 6, RoundingMode::HalfUp)->multipliedBy('100')->toScale(2, RoundingMode::HalfUp)
                : ($actual->isPositive() ? BigDecimal::of('100.00') : BigDecimal::of('0.00'));

            $safeDaily = $remaining->isPositive()
                ? $remaining->dividedBy((string) $daysRemaining, 4, RoundingMode::HalfUp)
                : BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);

            $status = 'ok';
            if ($actual->isGreaterThan($effective) && ($effective->isPositive() || $actual->isPositive())) {
                $status = 'exceeded';
            } elseif ((float) $utilPct->__toString() >= $alloc->alert_threshold_percent) {
                $status = 'warning';
            }

            $totalPlanned = $totalPlanned->plus($planned)->toScale(4, RoundingMode::HalfUp);
            $totalRolloverIn = $totalRolloverIn->plus($rolloverIn)->toScale(4, RoundingMode::HalfUp);
            $totalEffective = $totalEffective->plus($effective)->toScale(4, RoundingMode::HalfUp);
            $totalActual = $totalActual->plus($actual)->toScale(4, RoundingMode::HalfUp);

            $cat = $alloc->category_id !== null ? ($catById[$alloc->category_id] ?? null) : null;

            $allocationRows[] = [
                'allocation_id' => $alloc->id,
                'category_id' => $alloc->category_id,
                'category_name' => $cat !== null ? $cat->name : ($alloc->label ?? ucfirst($alloc->allocation_group->value)),
                'icon_key' => $cat !== null ? $cat->icon_key : 'zmdi-label',
                'color_token' => $cat !== null ? $cat->color_token : '#38bdf8',
                'allocation_group' => $alloc->allocation_group->value,
                'label' => $alloc->label,
                'planned_amount' => $planned->__toString(),
                'rollover_in_amount' => $rolloverIn->__toString(),
                'effective_budget' => $effective->__toString(),
                'actual_spent' => $actual->__toString(),
                'remaining' => $remaining->__toString(),
                'utilization_percent' => $utilPct->__toString(),
                'daily_safe_to_spend' => $safeDaily->__toString(),
                'alert_threshold_percent' => $alloc->alert_threshold_percent,
                'rollover_mode' => ($alloc->rollover_mode_override ?? $period->budget->default_rollover_mode)->value,
                'status' => $status,
            ];
        }

        // Collect unbudgeted spending (or roll into Flexible Bucket if flexible methodology has a flexible allocation)
        $unbudgeted = [];
        $unbudgetedTotal = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        foreach ($directSpendByCat as $catId => $spendDec) {
            if (isset($claimedCatIds[$catId]) || ! $spendDec->isPositive()) {
                continue;
            }
            $cat = $catById[$catId] ?? null;
            $unbudgetedTotal = $unbudgetedTotal->plus($spendDec)->toScale(4, RoundingMode::HalfUp);
            $unbudgeted[] = [
                'category_id' => $catId,
                'category_name' => $cat !== null ? $cat->name : "Category #{$catId}",
                'icon_key' => $cat !== null ? $cat->icon_key : 'zmdi-label',
                'color_token' => $cat !== null ? $cat->color_token : '#94a3b8',
                'actual_spent' => $spendDec->__toString(),
            ];
        }

        // If flexible methodology has an uncategorized 'flexible' bucket allocation, roll unbudgeted spend into it
        if ($period->budget->methodology === BudgetMethodology::FLEXIBLE && $unbudgetedTotal->isPositive()) {
            foreach ($allocationRows as &$row) {
                if ($row['category_id'] === null && $row['allocation_group'] === AllocationGroup::FLEXIBLE->value) {
                    $eff = BigDecimal::of($row['effective_budget']);
                    $newAct = BigDecimal::of($row['actual_spent'])->plus($unbudgetedTotal)->toScale(4, RoundingMode::HalfUp);
                    $rem = $eff->minus($newAct)->toScale(4, RoundingMode::HalfUp);
                    $row['actual_spent'] = $newAct->__toString();
                    $row['remaining'] = $rem->__toString();
                    $row['utilization_percent'] = $eff->isPositive()
                        ? $newAct->dividedBy($eff, 6, RoundingMode::HalfUp)->multipliedBy('100')->toScale(2, RoundingMode::HalfUp)->__toString()
                        : '100.00';
                    $row['status'] = $newAct->isGreaterThan($eff) ? 'exceeded' : ((float) $row['utilization_percent'] >= $row['alert_threshold_percent'] ? 'warning' : 'ok');
                    $totalActual = $totalActual->plus($unbudgetedTotal)->toScale(4, RoundingMode::HalfUp);
                    $unbudgeted = [];
                    $unbudgetedTotal = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
                    break;
                }
            }
            unset($row);
        }

        $totalRemaining = $totalEffective->minus($totalActual)->toScale(4, RoundingMode::HalfUp);
        $overallDailySafe = $totalRemaining->isPositive()
            ? $totalRemaining->dividedBy((string) $daysRemaining, 4, RoundingMode::HalfUp)
            : BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);

        return [
            'period_id' => $period->id,
            'budget_id' => $period->budget_id,
            'period_label' => $period->period_label,
            'start_date' => $from,
            'end_date' => $to,
            'status' => $period->status->value,
            'currency_code' => $period->budget->currency_code,
            'total_days' => $totalDays,
            'days_elapsed' => $daysElapsed,
            'days_remaining' => $daysRemaining,
            'summary' => [
                'expected_income_amount' => $period->expected_income_amount,
                'total_planned' => $totalPlanned->__toString(),
                'total_rollover_in' => $totalRolloverIn->__toString(),
                'total_effective_budget' => $totalEffective->__toString(),
                'total_actual_spent' => $totalActual->__toString(),
                'total_remaining' => $totalRemaining->__toString(),
                'daily_safe_to_spend' => $overallDailySafe->__toString(),
                'unbudgeted_spent_total' => $unbudgetedTotal->__toString(),
            ],
            'allocations' => $allocationRows,
            'unbudgeted_spending' => $unbudgeted,
        ];
    }

    /**
     * Collects $rootId and all its descendants that do NOT have their own explicit allocation.
     *
     * @param  array<int, list<int>>  $childrenByParent
     * @param  array<int, bool>  $explicitCatIds
     * @return list<int>
     */
    private function collectUnclaimedSubtree(int $rootId, array $childrenByParent, array $explicitCatIds): array
    {
        $result = [$rootId];
        $queue = $childrenByParent[$rootId] ?? [];

        while ($queue !== []) {
            $childId = array_shift($queue);
            if (isset($explicitCatIds[$childId])) {
                continue;
            }
            $result[] = $childId;
            foreach ($childrenByParent[$childId] ?? [] as $grandChild) {
                $queue[] = $grandChild;
            }
        }

        return $result;
    }
}
