<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Services;

use App\Domains\Budgets\Enums\AllocationGroup;
use App\Domains\Budgets\Enums\BudgetCadence;
use App\Domains\Budgets\Enums\BudgetPeriodStatus;
use App\Domains\Budgets\Models\Budget;
use App\Domains\Budgets\Models\BudgetAllocation;
use App\Domains\Budgets\Models\BudgetPeriod;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BudgetLifecycleService
{
    /**
     * @return array{start: Carbon, end: Carbon, label: string}
     */
    public function computePeriodBounds(Budget $budget, string $date): array
    {
        $target = Carbon::parse($date)->startOfDay();

        if ($budget->cadence === BudgetCadence::WEEKLY) {
            $start = $target->copy()->startOfWeek(Carbon::MONDAY);
            $end = $start->copy()->addDays(6);

            return [
                'start' => $start,
                'end' => $end,
                'label' => 'Week of '.$start->format('M j, Y'),
            ];
        }

        if ($budget->cadence === BudgetCadence::CUSTOM_CYCLE && $budget->cycle_start_day > 1) {
            $day = min(28, max(1, $budget->cycle_start_day));
            if ($target->day >= $day) {
                $start = Carbon::create($target->year, $target->month, $day)->startOfDay();
            } else {
                $prev = $target->copy()->subMonthNoOverflow();
                $start = Carbon::create($prev->year, $prev->month, $day)->startOfDay();
            }
            $nextStart = $start->copy()->addMonthNoOverflow();
            $end = $nextStart->copy()->subDay();

            return [
                'start' => $start,
                'end' => $end,
                'label' => $start->format('M j').' – '.$end->format('M j, Y'),
            ];
        }

        // Standard monthly
        $start = $target->copy()->startOfMonth();
        $end = $target->copy()->endOfMonth()->startOfDay();

        return [
            'start' => $start,
            'end' => $end,
            'label' => $start->format('M Y'),
        ];
    }

    public function ensurePeriodForDate(
        Budget $budget,
        string $date,
        bool $copyFromPrevious = true,
        ?string $expectedIncome = null,
    ): BudgetPeriod {
        $bounds = $this->computePeriodBounds($budget, $date);
        $startStr = $bounds['start']->toDateString();
        $endStr = $bounds['end']->toDateString();

        /** @var BudgetPeriod|null $existing */
        $existing = BudgetPeriod::query()
            ->withoutTenantScope()
            ->with('allocations.category')
            ->where('budget_id', $budget->id)
            ->whereDate('start_date', $startStr)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        // Overlap guard
        $overlaps = BudgetPeriod::query()
            ->withoutTenantScope()
            ->where('budget_id', $budget->id)
            ->whereDate('start_date', '<=', $endStr)
            ->whereDate('end_date', '>=', $startStr)
            ->exists();

        if ($overlaps) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Budget period overlaps with an existing period.',
                422,
            );
        }

        return DB::transaction(function () use ($budget, $bounds, $startStr, $endStr, $copyFromPrevious, $expectedIncome): BudgetPeriod {
            /** @var BudgetPeriod|null $previous */
            $previous = BudgetPeriod::query()
                ->withoutTenantScope()
                ->with('allocations')
                ->where('budget_id', $budget->id)
                ->whereDate('start_date', '<', $startStr)
                ->orderByDesc('start_date')
                ->first();

            $incomeStr = $expectedIncome !== null
                ? BigDecimal::of($expectedIncome)->toScale(4, RoundingMode::HalfUp)->__toString()
                : ($previous !== null ? $previous->expected_income_amount : '0.0000');

            /** @var BudgetPeriod $period */
            $period = BudgetPeriod::query()->create([
                'user_id' => $budget->user_id,
                'budget_id' => $budget->id,
                'period_label' => $bounds['label'],
                'start_date' => $startStr,
                'end_date' => $endStr,
                'expected_income_amount' => $incomeStr,
                'total_allocated_amount' => '0.0000',
                'status' => BudgetPeriodStatus::ACTIVE,
            ]);

            if ($copyFromPrevious && $previous !== null && $previous->allocations->isNotEmpty()) {
                $totalAlloc = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
                foreach ($previous->allocations as $prevAlloc) {
                    BudgetAllocation::query()->create([
                        'user_id' => $budget->user_id,
                        'budget_period_id' => $period->id,
                        'category_id' => $prevAlloc->category_id,
                        'allocation_group' => $prevAlloc->allocation_group,
                        'label' => $prevAlloc->label,
                        'planned_amount' => $prevAlloc->planned_amount,
                        'rollover_in_amount' => '0.0000',
                        'rollover_mode_override' => $prevAlloc->rollover_mode_override,
                        'alert_threshold_percent' => $prevAlloc->alert_threshold_percent,
                    ]);
                    $totalAlloc = $totalAlloc->plus(BigDecimal::of($prevAlloc->planned_amount))->toScale(4, RoundingMode::HalfUp);
                }

                $period->update(['total_allocated_amount' => $totalAlloc->__toString()]);
            }

            return $period->refresh()->load('allocations.category');
        });
    }

    /**
     * @param  list<array<string, mixed>>  $allocations
     */
    public function upsertAllocations(
        BudgetPeriod $period,
        array $allocations,
        ?string $expectedIncome = null,
    ): BudgetPeriod {
        if ($period->status === BudgetPeriodStatus::CLOSED) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'BUDGET_PERIOD_CLOSED: Closed budget periods cannot be modified.',
                409,
            );
        }

        return DB::transaction(function () use ($period, $allocations, $expectedIncome): BudgetPeriod {
            // Preserve existing rollover_in_amount keyed by category_id/label if rows are re-submitted
            $existingByCat = [];
            foreach ($period->allocations()->get() as $ex) {
                if ($ex->category_id !== null) {
                    $existingByCat[$ex->category_id] = $ex->rollover_in_amount;
                }
            }

            $period->allocations()->delete();

            $totalAllocated = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            foreach ($allocations as $row) {
                $planned = BigDecimal::of((string) ($row['planned_amount'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
                $catId = isset($row['category_id']) ? (int) $row['category_id'] : null;
                $rolloverIn = array_key_exists('rollover_in_amount', $row) && $row['rollover_in_amount'] !== null
                    ? BigDecimal::of((string) $row['rollover_in_amount'])->toScale(4, RoundingMode::HalfUp)->__toString()
                    : ($catId !== null && isset($existingByCat[$catId]) ? $existingByCat[$catId] : '0.0000');

                BudgetAllocation::query()->create([
                    'user_id' => $period->user_id,
                    'budget_period_id' => $period->id,
                    'category_id' => $catId,
                    'allocation_group' => (string) ($row['allocation_group'] ?? AllocationGroup::OTHER->value),
                    'label' => isset($row['label']) ? (string) $row['label'] : null,
                    'planned_amount' => $planned->__toString(),
                    'rollover_in_amount' => $rolloverIn,
                    'rollover_mode_override' => isset($row['rollover_mode_override']) && $row['rollover_mode_override'] !== ''
                        ? (string) $row['rollover_mode_override']
                        : null,
                    'alert_threshold_percent' => isset($row['alert_threshold_percent']) ? (int) $row['alert_threshold_percent'] : 80,
                ]);

                $totalAllocated = $totalAllocated->plus($planned)->toScale(4, RoundingMode::HalfUp);
            }

            $update = ['total_allocated_amount' => $totalAllocated->__toString()];
            if ($expectedIncome !== null) {
                $update['expected_income_amount'] = BigDecimal::of($expectedIncome)->toScale(4, RoundingMode::HalfUp)->__toString();
            }

            $period->update($update);

            return $period->refresh()->load('allocations.category');
        });
    }
}
