<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Http\Controllers;

use App\Domains\Budgets\Models\Budget;
use App\Domains\Budgets\Models\BudgetEnvelope;
use App\Domains\Budgets\Services\BudgetEnvelopeService;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class BudgetEnvelopeController
{
    public function __construct(
        private readonly BudgetEnvelopeService $envelopeService,
    ) {}

    public function index(int $budgetId): JsonResponse
    {
        /** @var Budget|null $budget */
        $budget = Budget::query()->withoutTenantScope()->find($budgetId);
        if ($budget === null || Gate::denies('view', $budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget not found.', 404);
        }

        $envelopes = BudgetEnvelope::query()
            ->withoutTenantScope()
            ->with('category')
            ->where('budget_id', $budget->id)
            ->where('is_archived', false)
            ->orderBy('name')
            ->get();

        return ApiResponder::ok($envelopes->map(fn (BudgetEnvelope $e): array => $this->serializeEnvelope($e, $budget->currency_code))->values()->all());
    }

    public function store(Request $request, int $budgetId): JsonResponse
    {
        /** @var Budget|null $budget */
        $budget = Budget::query()->withoutTenantScope()->find($budgetId);
        if ($budget === null || Gate::denies('update', $budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('user_id', $user->id)],
            'target_balance' => ['nullable', 'numeric', 'min:0'],
            'color_token' => ['nullable', 'string', 'max:32'],
            'icon_key' => ['nullable', 'string', 'max:64'],
        ]);

        $envelope = BudgetEnvelope::query()->create([
            'user_id' => $user->id,
            'budget_id' => $budget->id,
            'category_id' => isset($v['category_id']) ? (int) $v['category_id'] : null,
            'name' => (string) $v['name'],
            'current_balance' => '0.0000',
            'target_balance' => isset($v['target_balance'])
                ? BigDecimal::of((string) $v['target_balance'])->toScale(4, RoundingMode::HalfUp)->__toString()
                : null,
            'color_token' => isset($v['color_token']) ? (string) $v['color_token'] : '#38bdf8',
            'icon_key' => isset($v['icon_key']) ? (string) $v['icon_key'] : 'zmdi-folder-outline',
            'is_archived' => false,
        ]);

        $envelope->load('category');

        return ApiResponder::created($this->serializeEnvelope($envelope, $budget->currency_code));
    }

    public function update(Request $request, int $envelopeId): JsonResponse
    {
        /** @var BudgetEnvelope|null $envelope */
        $envelope = BudgetEnvelope::query()->withoutTenantScope()->with('budget')->find($envelopeId);
        if ($envelope === null || Gate::denies('update', $envelope->budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget envelope not found.', 404);
        }

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'target_balance' => ['nullable', 'numeric', 'min:0'],
            'color_token' => ['nullable', 'string', 'max:32'],
            'icon_key' => ['nullable', 'string', 'max:64'],
            'is_archived' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('target_balance', $v) && $v['target_balance'] !== null) {
            $v['target_balance'] = BigDecimal::of((string) $v['target_balance'])->toScale(4, RoundingMode::HalfUp)->__toString();
        }

        $envelope->update($v);
        $envelope->refresh()->load('category');

        return ApiResponder::ok($this->serializeEnvelope($envelope, $envelope->budget->currency_code));
    }

    public function destroy(int $envelopeId): JsonResponse
    {
        /** @var BudgetEnvelope|null $envelope */
        $envelope = BudgetEnvelope::query()->withoutTenantScope()->with('budget')->find($envelopeId);
        if ($envelope === null || Gate::denies('delete', $envelope->budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget envelope not found.', 404);
        }

        $envelope->update(['is_archived' => true]);

        return ApiResponder::ok(['archived' => true, 'id' => $envelopeId]);
    }

    public function fund(Request $request, int $envelopeId): JsonResponse
    {
        /** @var BudgetEnvelope|null $envelope */
        $envelope = BudgetEnvelope::query()->withoutTenantScope()->with('budget')->find($envelopeId);
        if ($envelope === null || Gate::denies('update', $envelope->budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget envelope not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        $v = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.0001'],
            'memo' => ['nullable', 'string', 'max:255'],
            'budget_period_id' => ['nullable', 'integer'],
        ]);

        $updated = $this->envelopeService->fund(
            $user,
            $envelope,
            (string) $v['amount'],
            isset($v['memo']) && is_string($v['memo']) ? $v['memo'] : null,
            isset($v['budget_period_id']) ? (int) $v['budget_period_id'] : null,
        );

        return ApiResponder::ok($this->serializeEnvelope($updated, $envelope->budget->currency_code));
    }

    public function reallocate(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $v = $request->validate([
            'from_envelope_id' => ['required', 'integer', Rule::exists('budget_envelopes', 'id')->where('user_id', $user->id)],
            'to_envelope_id' => ['required', 'integer', Rule::exists('budget_envelopes', 'id')->where('user_id', $user->id)],
            'amount' => ['required', 'numeric', 'min:0.0001'],
            'memo' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var BudgetEnvelope $from */
        $from = BudgetEnvelope::query()->withoutTenantScope()->with('budget')->where('user_id', $user->id)->findOrFail((int) $v['from_envelope_id']);
        /** @var BudgetEnvelope $to */
        $to = BudgetEnvelope::query()->withoutTenantScope()->with('budget')->where('user_id', $user->id)->findOrFail((int) $v['to_envelope_id']);

        $res = $this->envelopeService->reallocate(
            $user,
            $from,
            $to,
            (string) $v['amount'],
            isset($v['memo']) && is_string($v['memo']) ? $v['memo'] : null,
        );

        return ApiResponder::ok([
            'from_envelope' => $this->serializeEnvelope($res['from_envelope'], $from->budget->currency_code),
            'to_envelope' => $this->serializeEnvelope($res['to_envelope'], $to->budget->currency_code),
        ]);
    }

    public function release(Request $request, int $envelopeId): JsonResponse
    {
        /** @var BudgetEnvelope|null $envelope */
        $envelope = BudgetEnvelope::query()->withoutTenantScope()->with('budget')->find($envelopeId);
        if ($envelope === null || Gate::denies('update', $envelope->budget)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Budget envelope not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        $v = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.0001'],
            'memo' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $this->envelopeService->release(
            $user,
            $envelope,
            (string) $v['amount'],
            isset($v['memo']) && is_string($v['memo']) ? $v['memo'] : null,
        );

        return ApiResponder::ok($this->serializeEnvelope($updated, $envelope->budget->currency_code));
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeEnvelope(BudgetEnvelope $e, string $currencyCode): array
    {
        return [
            'id' => $e->id,
            'budget_id' => $e->budget_id,
            'category_id' => $e->category_id,
            'category_name' => $e->relationLoaded('category') && $e->category !== null ? $e->category->name : null,
            'name' => $e->name,
            'currency_code' => $currencyCode,
            'current_balance' => $e->current_balance,
            'target_balance' => $e->target_balance,
            'color_token' => $e->color_token,
            'icon_key' => $e->icon_key,
            'is_archived' => $e->is_archived,
        ];
    }
}
