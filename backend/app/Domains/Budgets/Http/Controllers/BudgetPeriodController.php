<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Http\Controllers;

use App\Domains\Budgets\Enums\AllocationGroup;
use App\Domains\Budgets\Enums\RolloverMode;
use App\Domains\Budgets\Models\Budget;
use App\Domains\Budgets\Models\BudgetAllocation;
use App\Domains\Budgets\Models\BudgetPeriod;
use App\Domains\Budgets\Services\BudgetAlertEvaluatorService;
use App\Domains\Budgets\Services\BudgetAllocationStrategyService;
use App\Domains\Budgets\Services\BudgetLifecycleService;
use App\Domains\Budgets\Services\BudgetRolloverService;
use App\Domains\Budgets\Services\BudgetVarianceService;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class BudgetPeriodController
{
    public function __construct(
        private readonly BudgetLifecycleService $lifecycleService,
        private readonly BudgetVarianceService $varianceService,
        private readonly BudgetAllocationStrategyService $strategyService,
        private readonly BudgetRolloverService $rolloverService,
        private readonly BudgetAlertEvaluatorService $alertEvaluatorService,
    ) {}

    public function index(int $budgetId): JsonResponse
    {
        /** @var Budget|null $budget */
        $budget = Budget::query()->withoutTenantScope()->find($budgetId);
        if ($budget === null || Gate::denies('view', $budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget not found.', 404);
        }

        $periods = BudgetPeriod::query()
            ->withoutTenantScope()
            ->with('allocations.category')
            ->where('budget_id', $budget->id)
            ->orderByDesc('start_date')
            ->get();

        return ApiResponder::ok($periods->map(fn (BudgetPeriod $p): array => $this->serializePeriod($p))->values()->all());
    }

    public function generate(Request $request, int $budgetId): JsonResponse
    {
        /** @var Budget|null $budget */
        $budget = Budget::query()->withoutTenantScope()->find($budgetId);
        if ($budget === null || Gate::denies('update', $budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget not found.', 404);
        }

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'copy_from_previous' => ['sometimes', 'boolean'],
            'expected_income_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $date = isset($v['date']) ? (string) $v['date'] : Carbon::today()->toDateString();
        $copy = array_key_exists('copy_from_previous', $v) ? (bool) $v['copy_from_previous'] : true;
        $income = isset($v['expected_income_amount']) ? (string) $v['expected_income_amount'] : null;

        $period = $this->lifecycleService->ensurePeriodForDate($budget, $date, $copy, $income);

        return ApiResponder::created($this->serializePeriod($period));
    }

    public function upsertAllocations(Request $request, int $periodId): JsonResponse
    {
        /** @var BudgetPeriod|null $period */
        $period = BudgetPeriod::query()->withoutTenantScope()->with('budget')->find($periodId);
        if ($period === null || Gate::denies('update', $period->budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget period not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'expected_income_amount' => ['nullable', 'numeric', 'min:0'],
            'allocations' => ['required', 'array'],
            'allocations.*.category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('user_id', $user->id)],
            'allocations.*.allocation_group' => ['sometimes', 'string', Rule::in(AllocationGroup::values())],
            'allocations.*.label' => ['nullable', 'string', 'max:120'],
            'allocations.*.planned_amount' => ['required', 'numeric', 'min:0'],
            'allocations.*.rollover_mode_override' => ['nullable', 'string', Rule::in(RolloverMode::values())],
            'allocations.*.alert_threshold_percent' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        /** @var list<array<string, mixed>> $allocs */
        $allocs = array_values(is_array($v['allocations']) ? $v['allocations'] : []);
        $expectedIncome = array_key_exists('expected_income_amount', $v) && $v['expected_income_amount'] !== null
            ? (string) $v['expected_income_amount']
            : null;

        $updated = $this->lifecycleService->upsertAllocations($period, $allocs, $expectedIncome);

        return ApiResponder::ok($this->serializePeriod($updated));
    }

    public function variance(int $periodId): JsonResponse
    {
        /** @var BudgetPeriod|null $period */
        $period = BudgetPeriod::query()->withoutTenantScope()->with('budget')->find($periodId);
        if ($period === null || Gate::denies('view', $period->budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget period not found.', 404);
        }

        return ApiResponder::ok($this->varianceService->calculate($period));
    }

    public function strategySummary(int $periodId): JsonResponse
    {
        /** @var BudgetPeriod|null $period */
        $period = BudgetPeriod::query()->withoutTenantScope()->with('budget')->find($periodId);
        if ($period === null || Gate::denies('view', $period->budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget period not found.', 404);
        }

        return ApiResponder::ok($this->strategyService->strategySummary($period));
    }

    public function autoAssignZbbRemainder(Request $request, int $periodId): JsonResponse
    {
        /** @var BudgetPeriod|null $period */
        $period = BudgetPeriod::query()->withoutTenantScope()->with('budget')->find($periodId);
        if ($period === null || Gate::denies('update', $period->budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget period not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'allocation_group' => ['sometimes', 'string', Rule::in(AllocationGroup::values())],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('user_id', $user->id)],
            'label' => ['nullable', 'string', 'max:120'],
        ]);

        $group = AllocationGroup::from((string) ($v['allocation_group'] ?? AllocationGroup::SAVINGS->value));
        $updated = $this->strategyService->autoAssignZbbRemainder(
            $period,
            $group,
            isset($v['category_id']) ? (int) $v['category_id'] : null,
            isset($v['label']) ? (string) $v['label'] : null,
        );

        return ApiResponder::ok([
            'period' => $this->serializePeriod($updated),
            'strategy' => $this->strategyService->strategySummary($updated),
        ]);
    }

    public function applyPercentageTargets(Request $request, int $periodId): JsonResponse
    {
        /** @var BudgetPeriod|null $period */
        $period = BudgetPeriod::query()->withoutTenantScope()->with('budget')->find($periodId);
        if ($period === null || Gate::denies('update', $period->budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget period not found.', 404);
        }

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'percentage_rules' => ['nullable', 'array'],
        ]);

        /** @var array<string, string>|null $rules */
        $rules = null;
        if (isset($v['percentage_rules']) && is_array($v['percentage_rules'])) {
            $rules = [];
            foreach ($v['percentage_rules'] as $k => $val) {
                $rules[(string) $k] = (string) $val;
            }
        }

        $updated = $this->strategyService->applyPercentageTargets($period, $rules);

        return ApiResponder::ok([
            'period' => $this->serializePeriod($updated),
            'strategy' => $this->strategyService->strategySummary($updated),
        ]);
    }

    public function previewClose(int $periodId): JsonResponse
    {
        /** @var BudgetPeriod|null $period */
        $period = BudgetPeriod::query()->withoutTenantScope()->with('budget')->find($periodId);
        if ($period === null || Gate::denies('view', $period->budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget period not found.', 404);
        }

        return ApiResponder::ok($this->rolloverService->previewClose($period));
    }

    public function alerts(Request $request, int $periodId): JsonResponse
    {
        /** @var BudgetPeriod|null $period */
        $period = BudgetPeriod::query()->withoutTenantScope()->with('budget')->find($periodId);
        if ($period === null || Gate::denies('view', $period->budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget period not found.', 404);
        }

        $dispatch = $request->boolean('dispatch', false);

        return ApiResponder::ok($this->alertEvaluatorService->evaluate($period, $dispatch));
    }

    public function close(Request $request, int $periodId): JsonResponse
    {
        /** @var BudgetPeriod|null $period */
        $period = BudgetPeriod::query()->withoutTenantScope()->with('budget')->find($periodId);
        if ($period === null || Gate::denies('update', $period->budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget period not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        $v = $request->validate([
            'savings_envelope_id' => ['nullable', 'integer', Rule::exists('budget_envelopes', 'id')->where('user_id', $user->id)],
        ]);

        $res = $this->rolloverService->closeAndRollover(
            $user,
            $period,
            isset($v['savings_envelope_id']) ? (int) $v['savings_envelope_id'] : null,
        );

        return ApiResponder::ok([
            'closed_period' => $this->serializePeriod($res['closed_period']),
            'next_period' => $this->serializePeriod($res['next_period']),
            'total_rollover_in' => $res['total_rollover_in'],
            'total_sweep_to_savings' => $res['total_sweep_to_savings'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializePeriod(BudgetPeriod $p): array
    {
        return [
            'id' => $p->id,
            'budget_id' => $p->budget_id,
            'period_label' => $p->period_label,
            'start_date' => $p->start_date->toDateString(),
            'end_date' => $p->end_date->toDateString(),
            'expected_income_amount' => $p->expected_income_amount,
            'total_allocated_amount' => $p->total_allocated_amount,
            'status' => $p->status->value,
            'closed_at' => $p->closed_at?->toIso8601String(),
            'allocations' => $p->relationLoaded('allocations')
                ? $p->allocations->map(static fn (BudgetAllocation $a): array => [
                    'id' => $a->id,
                    'category_id' => $a->category_id,
                    'category_name' => $a->relationLoaded('category') && $a->category !== null ? $a->category->name : null,
                    'allocation_group' => $a->allocation_group->value,
                    'label' => $a->label,
                    'planned_amount' => $a->planned_amount,
                    'rollover_in_amount' => $a->rollover_in_amount,
                    'rollover_mode_override' => $a->rollover_mode_override?->value,
                    'alert_threshold_percent' => $a->alert_threshold_percent,
                ])->values()->all()
                : [],
        ];
    }
}
