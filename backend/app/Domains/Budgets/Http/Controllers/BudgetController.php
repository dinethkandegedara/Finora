<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Http\Controllers;

use App\Domains\Budgets\Enums\BudgetCadence;
use App\Domains\Budgets\Enums\BudgetMethodology;
use App\Domains\Budgets\Enums\RolloverMode;
use App\Domains\Budgets\Models\Budget;
use App\Domains\Budgets\Services\BudgetLifecycleService;
use App\Domains\Budgets\Services\UnallocatedFundsService;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class BudgetController
{
    public function __construct(
        private readonly BudgetLifecycleService $lifecycleService,
        private readonly UnallocatedFundsService $unallocatedFundsService,
    ) {}

    public function unallocatedFunds(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponder::ok($this->unallocatedFundsService->calculate($user));
    }

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $budgets = Budget::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return ApiResponder::ok($budgets->map(fn (Budget $b): array => $this->serializeBudget($b))->values()->all());
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'methodology' => ['required', 'string', Rule::in(BudgetMethodology::values())],
            'cadence' => ['sometimes', 'string', Rule::in(BudgetCadence::values())],
            'cycle_start_day' => ['sometimes', 'integer', 'min:1', 'max:28'],
            'currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'default_rollover_mode' => ['sometimes', 'string', Rule::in(RolloverMode::values())],
            'percentage_rules_json' => ['nullable', 'array'],
            'expected_income_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        if (isset($v['percentage_rules_json']) && is_array($v['percentage_rules_json'])) {
            $err = $this->validatePercentageRules($v['percentage_rules_json']);
            if ($err !== null) {
                return ApiResponder::error(ErrorCode::VALIDATION_FAILED, $err, 422, ['percentage_rules_json' => [$err]]);
            }
        }

        $budget = Budget::query()->create([
            'user_id' => $user->id,
            'name' => (string) $v['name'],
            'methodology' => (string) $v['methodology'],
            'cadence' => (string) ($v['cadence'] ?? BudgetCadence::MONTHLY->value),
            'cycle_start_day' => isset($v['cycle_start_day']) ? (int) $v['cycle_start_day'] : 1,
            'currency_code' => strtoupper((string) $v['currency_code']),
            'default_rollover_mode' => (string) ($v['default_rollover_mode'] ?? RolloverMode::RESET->value),
            'percentage_rules_json' => $v['percentage_rules_json'] ?? null,
            'is_active' => true,
        ]);

        // Auto-generate current active period on creation
        $this->lifecycleService->ensurePeriodForDate(
            $budget,
            Carbon::today()->toDateString(),
            false,
            isset($v['expected_income_amount']) ? (string) $v['expected_income_amount'] : null,
        );

        return ApiResponder::created($this->serializeBudget($budget));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var Budget|null $budget */
        $budget = Budget::query()->withoutTenantScope()->find($id);
        if ($budget === null || Gate::denies('update', $budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget not found.', 404);
        }

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'methodology' => ['sometimes', 'string', Rule::in(BudgetMethodology::values())],
            'cadence' => ['sometimes', 'string', Rule::in(BudgetCadence::values())],
            'cycle_start_day' => ['sometimes', 'integer', 'min:1', 'max:28'],
            'default_rollover_mode' => ['sometimes', 'string', Rule::in(RolloverMode::values())],
            'percentage_rules_json' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($v['percentage_rules_json']) && is_array($v['percentage_rules_json'])) {
            $err = $this->validatePercentageRules($v['percentage_rules_json']);
            if ($err !== null) {
                return ApiResponder::error(ErrorCode::VALIDATION_FAILED, $err, 422, ['percentage_rules_json' => [$err]]);
            }
        }

        $budget->update($v);
        $budget->refresh();

        return ApiResponder::ok($this->serializeBudget($budget));
    }

    public function destroy(int $id): JsonResponse
    {
        /** @var Budget|null $budget */
        $budget = Budget::query()->withoutTenantScope()->find($id);
        if ($budget === null || Gate::denies('delete', $budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget not found.', 404);
        }

        $budget->delete();

        return ApiResponder::ok(['deleted' => true, 'id' => $id]);
    }

    /**
     * @param  array<mixed>  $rules
     */
    private function validatePercentageRules(array $rules): ?string
    {
        if ($rules === []) {
            return null;
        }
        $sum = BigDecimal::zero()->toScale(2, RoundingMode::HalfUp);
        foreach ($rules as $pct) {
            if (! is_numeric($pct)) {
                return 'All percentage rules must be numeric.';
            }
            $dec = BigDecimal::of((string) $pct)->toScale(2, RoundingMode::HalfUp);
            if ($dec->isNegative()) {
                return 'Percentage values cannot be negative.';
            }
            $sum = $sum->plus($dec)->toScale(2, RoundingMode::HalfUp);
        }

        if (! $sum->isEqualTo(BigDecimal::of('100.00'))) {
            return "Percentage rules must sum strictly to 100.00% (currently {$sum}%).";
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeBudget(Budget $b): array
    {
        return [
            'id' => $b->id,
            'name' => $b->name,
            'methodology' => $b->methodology->value,
            'cadence' => $b->cadence->value,
            'cycle_start_day' => $b->cycle_start_day,
            'currency_code' => $b->currency_code,
            'default_rollover_mode' => $b->default_rollover_mode->value,
            'percentage_rules_json' => $b->percentage_rules_json,
            'is_active' => $b->is_active,
            'created_at' => $b->created_at->toIso8601String(),
        ];
    }
}
