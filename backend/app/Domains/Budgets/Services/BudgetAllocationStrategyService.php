<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Services;

use App\Domains\Budgets\Enums\AllocationGroup;
use App\Domains\Budgets\Enums\BudgetPeriodStatus;
use App\Domains\Budgets\Models\BudgetAllocation;
use App\Domains\Budgets\Models\BudgetPeriod;
use App\Domains\Reference\Models\Currency;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Money\MoneyMathService;
use App\Shared\Money\MoneyValue;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class BudgetAllocationStrategyService
{
    public function __construct(
        private readonly BudgetVarianceService $varianceService,
        private readonly MoneyMathService $moneyMath,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function strategySummary(BudgetPeriod $period): array
    {
        $period->loadMissing(['budget', 'allocations']);
        $variance = $this->varianceService->calculate($period);

        $expectedIncome = BigDecimal::of($period->expected_income_amount)->toScale(4, RoundingMode::HalfUp);
        $totalAllocated = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);

        /** @var array<string, BigDecimal> $allocatedByGroup */
        $allocatedByGroup = [];
        /** @var array<string, BigDecimal> $actualByGroup */
        $actualByGroup = [];

        /** @var list<array<string, mixed>> $varAllocs */
        $varAllocs = $variance['allocations'];
        foreach ($varAllocs as $row) {
            $grp = (string) $row['allocation_group'];
            $planned = BigDecimal::of((string) $row['planned_amount'])->toScale(4, RoundingMode::HalfUp);
            $actual = BigDecimal::of((string) $row['actual_spent'])->toScale(4, RoundingMode::HalfUp);
            $totalAllocated = $totalAllocated->plus($planned)->toScale(4, RoundingMode::HalfUp);
            $allocatedByGroup[$grp] = ($allocatedByGroup[$grp] ?? BigDecimal::zero()->toScale(4, RoundingMode::HalfUp))
                ->plus($planned)
                ->toScale(4, RoundingMode::HalfUp);
            $actualByGroup[$grp] = ($actualByGroup[$grp] ?? BigDecimal::zero()->toScale(4, RoundingMode::HalfUp))
                ->plus($actual)
                ->toScale(4, RoundingMode::HalfUp);
        }

        $zbbUnassigned = $expectedIncome->minus($totalAllocated)->toScale(4, RoundingMode::HalfUp);
        $zbbStatus = 'balanced';
        if ($zbbUnassigned->isPositive()) {
            $zbbStatus = 'under_allocated';
        } elseif ($zbbUnassigned->isNegative()) {
            $zbbStatus = 'over_allocated';
        }

        $rules = $period->budget->percentage_rules_json;
        if (! is_array($rules) || $rules === []) {
            $rules = ['needs' => '50.00', 'wants' => '30.00', 'savings' => '20.00'];
        }

        $targetsByGroup = $this->computeGroupTargets($period, $rules);
        $groups = [];
        foreach ($rules as $groupKey => $pctStr) {
            $target = $targetsByGroup[$groupKey] ?? '0.0000';
            $alloc = ($allocatedByGroup[$groupKey] ?? BigDecimal::zero()->toScale(4, RoundingMode::HalfUp))->__toString();
            $act = ($actualByGroup[$groupKey] ?? BigDecimal::zero()->toScale(4, RoundingMode::HalfUp))->__toString();
            $groups[] = [
                'allocation_group' => $groupKey,
                'target_percent' => BigDecimal::of((string) $pctStr)->toScale(2, RoundingMode::HalfUp)->__toString(),
                'target_amount' => $target,
                'allocated_amount' => $alloc,
                'actual_spent' => $act,
                'variance_from_target' => BigDecimal::of($alloc)->minus(BigDecimal::of($target))->toScale(4, RoundingMode::HalfUp)->__toString(),
            ];
        }

        return [
            'period_id' => $period->id,
            'methodology' => $period->budget->methodology->value,
            'currency_code' => $period->budget->currency_code,
            'expected_income_amount' => $expectedIncome->__toString(),
            'total_allocated_amount' => $totalAllocated->__toString(),
            'zbb_unassigned' => $zbbUnassigned->__toString(),
            'zbb_status' => $zbbStatus,
            'percentage_rules' => $rules,
            'group_breakdown' => $groups,
        ];
    }

    public function autoAssignZbbRemainder(
        BudgetPeriod $period,
        AllocationGroup $targetGroup = AllocationGroup::SAVINGS,
        ?int $categoryId = null,
        ?string $label = null,
    ): BudgetPeriod {
        if ($period->status === BudgetPeriodStatus::CLOSED) {
            throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'BUDGET_PERIOD_CLOSED: Cannot assign remainder on a closed period.', 409);
        }

        return DB::transaction(function () use ($period, $targetGroup, $categoryId, $label): BudgetPeriod {
            $period->refresh()->load('allocations');
            $totalAlloc = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            foreach ($period->allocations as $a) {
                $totalAlloc = $totalAlloc->plus(BigDecimal::of($a->planned_amount))->toScale(4, RoundingMode::HalfUp);
            }

            $remainder = BigDecimal::of($period->expected_income_amount)->minus($totalAlloc)->toScale(4, RoundingMode::HalfUp);
            if (! $remainder->isPositive()) {
                throw new FinoraDomainException(
                    ErrorCode::VALIDATION_FAILED,
                    'No positive unassigned income remainder available to sweep.',
                    422,
                );
            }

            /** @var BudgetAllocation|null $existing */
            $existing = $period->allocations->first(static function (BudgetAllocation $a) use ($targetGroup, $categoryId): bool {
                if ($categoryId !== null) {
                    return $a->category_id === $categoryId;
                }

                return $a->allocation_group === $targetGroup && $a->category_id === null;
            });

            if ($existing !== null) {
                $nextPlanned = BigDecimal::of($existing->planned_amount)->plus($remainder)->toScale(4, RoundingMode::HalfUp);
                $existing->update(['planned_amount' => $nextPlanned->__toString()]);
            } else {
                BudgetAllocation::query()->create([
                    'user_id' => $period->user_id,
                    'budget_period_id' => $period->id,
                    'category_id' => $categoryId,
                    'allocation_group' => $targetGroup,
                    'label' => $label ?? ucfirst($targetGroup->value).' Allocation',
                    'planned_amount' => $remainder->__toString(),
                    'rollover_in_amount' => '0.0000',
                    'alert_threshold_percent' => 80,
                ]);
            }

            $period->update([
                'total_allocated_amount' => $totalAlloc->plus($remainder)->toScale(4, RoundingMode::HalfUp)->__toString(),
            ]);

            return $period->refresh()->load('allocations.category');
        });
    }

    /**
     * @param  array<string, string>|null  $rulesOverride
     */
    public function applyPercentageTargets(BudgetPeriod $period, ?array $rulesOverride = null): BudgetPeriod
    {
        if ($period->status === BudgetPeriodStatus::CLOSED) {
            throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'BUDGET_PERIOD_CLOSED: Cannot apply targets on a closed period.', 409);
        }

        $period->loadMissing('budget');
        $rules = $rulesOverride ?? $period->budget->percentage_rules_json ?? ['needs' => '50.00', 'wants' => '30.00', 'savings' => '20.00'];
        $this->assertRulesSumTo100($rules);

        $targets = $this->computeGroupTargets($period, $rules);

        return DB::transaction(function () use ($period, $rules, $rulesOverride, $targets): BudgetPeriod {
            if ($rulesOverride !== null) {
                $period->budget->update(['percentage_rules_json' => $rules]);
            }

            $totalAllocated = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            foreach ($targets as $groupKey => $targetAmount) {
                $group = AllocationGroup::tryFrom($groupKey) ?? AllocationGroup::OTHER;

                /** @var BudgetAllocation|null $existing */
                $existing = $period->allocations()
                    ->where('allocation_group', $group->value)
                    ->whereNull('category_id')
                    ->first();

                if ($existing !== null) {
                    $existing->update(['planned_amount' => $targetAmount]);
                } else {
                    BudgetAllocation::query()->create([
                        'user_id' => $period->user_id,
                        'budget_period_id' => $period->id,
                        'category_id' => null,
                        'allocation_group' => $group,
                        'label' => ucfirst($group->value).' Target',
                        'planned_amount' => $targetAmount,
                        'rollover_in_amount' => '0.0000',
                        'alert_threshold_percent' => 80,
                    ]);
                }
                $totalAllocated = $totalAllocated->plus(BigDecimal::of($targetAmount))->toScale(4, RoundingMode::HalfUp);
            }

            $period->update(['total_allocated_amount' => $totalAllocated->__toString()]);

            return $period->refresh()->load('allocations.category');
        });
    }

    /**
     * @param  array<string, string>  $rules
     * @return array<string, string>
     */
    private function computeGroupTargets(BudgetPeriod $period, array $rules): array
    {
        $expectedDec = BigDecimal::of($period->expected_income_amount)->toScale(4, RoundingMode::HalfUp);
        if (! $expectedDec->isPositive()) {
            $zeros = [];
            foreach (array_keys($rules) as $k) {
                $zeros[$k] = '0.0000';
            }

            return $zeros;
        }

        $currency = $period->budget->currency_code;
        $scale = (int) (Currency::query()->where('code', $currency)->value('decimal_digits') ?? 2);

        $positiveWeights = [];
        $targets = [];
        foreach ($rules as $k => $v) {
            if (BigDecimal::of((string) $v)->isPositive()) {
                $positiveWeights[$k] = (string) $v;
            } else {
                $targets[$k] = '0.0000';
            }
        }

        if ($positiveWeights !== []) {
            $allocated = $this->moneyMath->allocateByWeights(
                new MoneyValue($expectedDec->__toString(), $currency, $scale),
                $positiveWeights,
            );
            foreach ($allocated as $k => $mv) {
                $targets[(string) $k] = $mv->amount;
            }
        }

        return $targets;
    }

    /**
     * @param  array<string, string>  $rules
     */
    private function assertRulesSumTo100(array $rules): void
    {
        $sum = BigDecimal::zero()->toScale(2, RoundingMode::HalfUp);
        foreach ($rules as $val) {
            $dec = BigDecimal::of((string) $val)->toScale(2, RoundingMode::HalfUp);
            if ($dec->isNegative()) {
                throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'Percentage values cannot be negative.', 422);
            }
            $sum = $sum->plus($dec)->toScale(2, RoundingMode::HalfUp);
        }

        if (! $sum->isEqualTo(BigDecimal::of('100.00'))) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                "Percentage rules must sum strictly to 100.00% (got {$sum}%).",
                422,
            );
        }
    }
}
