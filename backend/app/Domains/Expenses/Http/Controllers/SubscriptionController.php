<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Http\Controllers;

use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Expenses\Enums\SubscriptionBillingCycle;
use App\Domains\Expenses\Enums\SubscriptionStatus;
use App\Domains\Expenses\Http\Resources\SubscriptionResource;
use App\Domains\Expenses\Models\Subscription;
use App\Domains\Expenses\Services\SubscriptionService;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SubscriptionController
{
    public function __construct(
        private readonly SubscriptionService $subscriptionService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = Subscription::query()
            ->withoutTenantScope()
            ->with(['category', 'financialAccount', 'merchant'])
            ->where('user_id', $user->id)
            ->orderBy('next_billing_date')
            ->orderBy('name');

        if (is_string($request->query('status')) && $request->query('status') !== '' && $request->query('status') !== 'all') {
            $query->where('status', $request->query('status'));
        }

        return ApiResponder::ok(SubscriptionResource::collection($query->get())->resolve());
    }

    public function summary(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponder::ok($this->subscriptionService->getSummary($user));
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'merchant_id' => ['nullable', 'integer', Rule::exists('merchants', 'id')->where('user_id', $user->id)],
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('user_id', $user->id)
                    ->where('domain_type', CategoryDomainType::EXPENSE->value),
            ],
            'financial_account_id' => ['nullable', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'billing_cycle' => ['required', 'string', Rule::in(SubscriptionBillingCycle::values())],
            'amount' => ['required', 'numeric', 'min:0.0001'],
            'currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'next_billing_date' => ['required', 'date_format:Y-m-d'],
            'trial_ends_at' => ['nullable', 'date_format:Y-m-d'],
            'cancel_reminder_days' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'status' => ['sometimes', 'string', Rule::in(SubscriptionStatus::values())],
            'auto_renew' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $sub = Subscription::query()->create([
            'user_id' => $user->id,
            'name' => (string) $v['name'],
            'merchant_id' => isset($v['merchant_id']) ? (int) $v['merchant_id'] : null,
            'category_id' => (int) $v['category_id'],
            'financial_account_id' => isset($v['financial_account_id']) ? (int) $v['financial_account_id'] : null,
            'billing_cycle' => (string) $v['billing_cycle'],
            'amount' => BigDecimal::of((string) $v['amount'])->toScale(4, RoundingMode::HalfUp)->__toString(),
            'currency_code' => strtoupper((string) $v['currency_code']),
            'start_date' => (string) $v['start_date'],
            'next_billing_date' => (string) $v['next_billing_date'],
            'trial_ends_at' => isset($v['trial_ends_at']) ? (string) $v['trial_ends_at'] : null,
            'cancel_reminder_days' => isset($v['cancel_reminder_days']) ? (int) $v['cancel_reminder_days'] : 3,
            'status' => (string) ($v['status'] ?? SubscriptionStatus::ACTIVE->value),
            'auto_renew' => array_key_exists('auto_renew', $v) ? (bool) $v['auto_renew'] : true,
            'notes' => isset($v['notes']) ? (string) $v['notes'] : null,
        ]);

        $sub->load(['category', 'financialAccount', 'merchant']);

        return ApiResponder::created((new SubscriptionResource($sub))->resolve());
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var Subscription|null $sub */
        $sub = Subscription::query()->withoutTenantScope()->find($id);
        if ($sub === null || Gate::denies('update', $sub)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Subscription not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'merchant_id' => ['nullable', 'integer', Rule::exists('merchants', 'id')->where('user_id', $user->id)],
            'category_id' => [
                'sometimes',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('user_id', $user->id)
                    ->where('domain_type', CategoryDomainType::EXPENSE->value),
            ],
            'financial_account_id' => ['nullable', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'billing_cycle' => ['sometimes', 'string', Rule::in(SubscriptionBillingCycle::values())],
            'amount' => ['sometimes', 'numeric', 'min:0.0001'],
            'next_billing_date' => ['sometimes', 'date_format:Y-m-d'],
            'trial_ends_at' => ['nullable', 'date_format:Y-m-d'],
            'cancel_reminder_days' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'status' => ['sometimes', 'string', Rule::in(SubscriptionStatus::values())],
            'auto_renew' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $payload = [];
        foreach ([
            'name', 'merchant_id', 'category_id', 'financial_account_id', 'billing_cycle',
            'next_billing_date', 'trial_ends_at', 'cancel_reminder_days', 'status', 'auto_renew', 'notes',
        ] as $field) {
            if (array_key_exists($field, $v)) {
                $payload[$field] = $v[$field];
            }
        }

        if (isset($v['amount'])) {
            $newAmt = BigDecimal::of((string) $v['amount'])->toScale(4, RoundingMode::HalfUp);
            if (! $newAmt->isEqualTo(BigDecimal::of($sub->amount))) {
                $payload['previous_amount'] = $sub->amount;
                $payload['amount'] = $newAmt->__toString();
            }
        }

        $sub->update($payload);
        $sub->refresh()->load(['category', 'financialAccount', 'merchant']);

        return ApiResponder::ok((new SubscriptionResource($sub))->resolve());
    }

    public function destroy(int $id): JsonResponse
    {
        /** @var Subscription|null $sub */
        $sub = Subscription::query()->withoutTenantScope()->find($id);
        if ($sub === null || Gate::denies('delete', $sub)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Subscription not found.', 404);
        }

        $sub->update(['status' => SubscriptionStatus::CANCELLED]);
        $sub->refresh()->load(['category', 'financialAccount', 'merchant']);

        return ApiResponder::ok((new SubscriptionResource($sub))->resolve());
    }

    public function pay(Request $request, int $id): JsonResponse
    {
        /** @var Subscription|null $sub */
        $sub = Subscription::query()->withoutTenantScope()->find($id);
        if ($sub === null || Gate::denies('update', $sub)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Subscription not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'financial_account_id' => ['nullable', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'amount' => ['nullable', 'numeric', 'min:0.0001'],
            'payment_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $res = $this->subscriptionService->recordPayment($user, $sub, $v);

        return ApiResponder::created([
            'subscription' => (new SubscriptionResource($res['subscription']))->resolve(),
            'transaction_id' => $res['transaction']->id,
            'price_change_detected' => $res['price_change_detected'],
            'price_delta_percent' => $res['price_delta_percent'],
        ]);
    }
}
