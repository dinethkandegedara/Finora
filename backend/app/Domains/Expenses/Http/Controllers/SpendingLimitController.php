<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Http\Controllers;

use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Expenses\Enums\SpendingLimitPeriod;
use App\Domains\Expenses\Enums\SpendingLimitScope;
use App\Domains\Expenses\Models\SpendingLimit;
use App\Domains\Expenses\Services\SpendingLimitEvaluatorService;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SpendingLimitController
{
    public function __construct(
        private readonly SpendingLimitEvaluatorService $evaluator,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $limits = SpendingLimit::query()
            ->withoutTenantScope()
            ->with(['category', 'merchant'])
            ->where('user_id', $user->id)
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $payload = [];
        foreach ($limits as $limit) {
            $payload[] = $this->evaluator->evaluate($user, $limit);
        }

        return ApiResponder::ok($payload);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'scope_type' => ['required', 'string', Rule::in(SpendingLimitScope::values())],
            'category_id' => [
                'nullable',
                'required_if:scope_type,category',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('user_id', $user->id)
                    ->where('domain_type', CategoryDomainType::EXPENSE->value),
            ],
            'merchant_id' => [
                'nullable',
                'required_if:scope_type,merchant',
                'integer',
                Rule::exists('merchants', 'id')->where('user_id', $user->id),
            ],
            'period_type' => ['required', 'string', Rule::in(SpendingLimitPeriod::values())],
            'limit_amount' => ['required', 'numeric', 'min:0.0001'],
            'currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'warning_threshold_percent' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $limit = SpendingLimit::query()->create([
            'user_id' => $user->id,
            'name' => (string) $v['name'],
            'scope_type' => (string) $v['scope_type'],
            'category_id' => isset($v['category_id']) ? (int) $v['category_id'] : null,
            'merchant_id' => isset($v['merchant_id']) ? (int) $v['merchant_id'] : null,
            'period_type' => (string) $v['period_type'],
            'limit_amount' => BigDecimal::of((string) $v['limit_amount'])->toScale(4, RoundingMode::HalfUp)->__toString(),
            'currency_code' => strtoupper((string) $v['currency_code']),
            'warning_threshold_percent' => isset($v['warning_threshold_percent']) ? (int) $v['warning_threshold_percent'] : 80,
            'is_active' => array_key_exists('is_active', $v) ? (bool) $v['is_active'] : true,
        ]);

        $limit->load(['category', 'merchant']);

        return ApiResponder::created($this->evaluator->evaluate($user, $limit));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var SpendingLimit|null $limit */
        $limit = SpendingLimit::query()->withoutTenantScope()->find($id);
        if ($limit === null || Gate::denies('update', $limit)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Spending limit not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'period_type' => ['sometimes', 'string', Rule::in(SpendingLimitPeriod::values())],
            'limit_amount' => ['sometimes', 'numeric', 'min:0.0001'],
            'warning_threshold_percent' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $payload = [];
        foreach (['name', 'period_type', 'warning_threshold_percent', 'is_active'] as $field) {
            if (array_key_exists($field, $v)) {
                $payload[$field] = $v[$field];
            }
        }
        if (isset($v['limit_amount'])) {
            $payload['limit_amount'] = BigDecimal::of((string) $v['limit_amount'])->toScale(4, RoundingMode::HalfUp)->__toString();
        }

        $limit->update($payload);
        $limit->refresh()->load(['category', 'merchant']);

        return ApiResponder::ok($this->evaluator->evaluate($user, $limit));
    }

    public function destroy(int $id): JsonResponse
    {
        /** @var SpendingLimit|null $limit */
        $limit = SpendingLimit::query()->withoutTenantScope()->find($id);
        if ($limit === null || Gate::denies('delete', $limit)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Spending limit not found.', 404);
        }

        $limit->delete();

        return ApiResponder::ok(['deleted' => true, 'id' => $id]);
    }
}
