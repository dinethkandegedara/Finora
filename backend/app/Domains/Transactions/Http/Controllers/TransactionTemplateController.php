<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Transactions\DTOs\CreateTransactionDto;
use App\Domains\Transactions\DTOs\TransactionSplitDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Http\Resources\TransactionResource;
use App\Domains\Transactions\Models\TransactionTemplate;
use App\Domains\Transactions\Services\TransactionPostingService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TransactionTemplateController
{
    public function __construct(
        private readonly TransactionPostingService $postingService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $templates = TransactionTemplate::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->orderByDesc('usage_count')
            ->orderBy('name')
            ->get();

        $payload = [];
        foreach ($templates as $tpl) {
            $payload[] = $this->serialize($tpl);
        }

        return ApiResponder::ok($payload);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $this->validatePayload($request, $user, false);

        $tpl = TransactionTemplate::query()->withoutTenantScope()->create([
            'user_id' => $user->id,
            'name' => trim((string) $validated['name']),
            'transaction_type' => (string) $validated['transaction_type'],
            'financial_account_id' => isset($validated['financial_account_id']) ? (int) $validated['financial_account_id'] : null,
            'counter_account_id' => isset($validated['counter_account_id']) ? (int) $validated['counter_account_id'] : null,
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'default_amount' => isset($validated['default_amount']) ? (string) $validated['default_amount'] : null,
            'currency_code' => isset($validated['currency_code']) ? strtoupper((string) $validated['currency_code']) : null,
            'payee' => isset($validated['payee']) && is_string($validated['payee']) ? trim($validated['payee']) : null,
            'description' => isset($validated['description']) && is_string($validated['description']) ? trim($validated['description']) : null,
            'notes' => isset($validated['notes']) && is_string($validated['notes']) ? trim($validated['notes']) : null,
            'default_splits_json' => $validated['default_splits_json'] ?? null,
            'default_tag_ids' => isset($validated['default_tag_ids']) && is_array($validated['default_tag_ids'])
                ? array_values(array_map(intval(...), $validated['default_tag_ids']))
                : null,
        ]);

        return ApiResponder::created($this->serialize($tpl));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var TransactionTemplate|null $tpl */
        $tpl = TransactionTemplate::query()->withoutTenantScope()->find($id);
        if ($tpl === null || Gate::denies('update', $tpl)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Transaction template not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        $validated = $this->validatePayload($request, $user, true);

        $tpl->fill($validated)->save();

        return ApiResponder::ok($this->serialize($tpl->refresh()));
    }

    public function destroy(int $id): JsonResponse
    {
        /** @var TransactionTemplate|null $tpl */
        $tpl = TransactionTemplate::query()->withoutTenantScope()->find($id);
        if ($tpl === null || Gate::denies('delete', $tpl)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Transaction template not found.', 404);
        }

        $tpl->delete();

        return ApiResponder::ok(['deleted' => true]);
    }

    public function apply(Request $request, int $id): JsonResponse
    {
        /** @var TransactionTemplate|null $tpl */
        $tpl = TransactionTemplate::query()->withoutTenantScope()->find($id);
        if ($tpl === null || Gate::denies('view', $tpl)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Transaction template not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $overrides */
        $overrides = $request->validate([
            'transaction_date' => ['sometimes', 'date_format:Y-m-d'],
            'amount' => ['sometimes', 'string', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'financial_account_id' => ['sometimes', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $accountId = isset($overrides['financial_account_id'])
            ? (int) $overrides['financial_account_id']
            : $tpl->financial_account_id;
        $amount = isset($overrides['amount'])
            ? (string) $overrides['amount']
            : $tpl->default_amount;

        if ($accountId === null || $amount === null) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Account and amount are required to apply this template.',
                422,
            );
        }

        $splits = [];
        $isSplit = is_array($tpl->default_splits_json) && count($tpl->default_splits_json) >= 2;
        if ($isSplit) {
            foreach ($tpl->default_splits_json as $sRow) {
                $splits[] = new TransactionSplitDto(
                    categoryId: (int) ($sRow['category_id'] ?? 0),
                    amount: (string) ($sRow['amount'] ?? '0'),
                    memo: isset($sRow['memo']) && is_string($sRow['memo']) ? $sRow['memo'] : null,
                    tagIds: isset($sRow['tag_ids']) && is_array($sRow['tag_ids'])
                        ? array_values(array_map(intval(...), $sRow['tag_ids']))
                        : [],
                );
            }
        }

        $txn = $this->postingService->create($user, new CreateTransactionDto(
            transactionType: $tpl->transaction_type,
            financialAccountId: $accountId,
            transactionDate: isset($overrides['transaction_date']) ? (string) $overrides['transaction_date'] : now()->toDateString(),
            amount: $amount,
            description: $tpl->description ?? $tpl->name,
            counterAccountId: $tpl->counter_account_id,
            categoryId: $isSplit ? null : $tpl->category_id,
            payee: $tpl->payee,
            notes: array_key_exists('notes', $overrides)
                ? (is_string($overrides['notes']) ? $overrides['notes'] : null)
                : $tpl->notes,
            isSplit: $isSplit,
            splits: $splits,
            tagIds: $tpl->default_tag_ids ?? [],
        ));

        $tpl->increment('usage_count');
        $tpl->forceFill(['last_used_at' => now()])->save();

        return ApiResponder::created((new TransactionResource($txn))->resolve($request));
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, User $user, bool $isUpdate): array
    {
        $req = $isUpdate ? 'sometimes' : 'required';
        $types = array_map(fn (TransactionType $t): string => $t->value, TransactionType::cases());

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'name' => [$req, 'string', 'max:120'],
            'transaction_type' => [$req, 'string', Rule::in($types)],
            'financial_account_id' => ['nullable', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'counter_account_id' => ['nullable', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('user_id', $user->id)],
            'default_amount' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'currency_code' => ['nullable', 'string', 'size:3'],
            'payee' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'default_splits_json' => ['nullable', 'array'],
            'default_tag_ids' => ['nullable', 'array'],
            'default_tag_ids.*' => ['integer', Rule::exists('tags', 'id')->where('user_id', $user->id)],
        ]);

        return $validated;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(TransactionTemplate $tpl): array
    {
        return [
            'id' => $tpl->id,
            'name' => $tpl->name,
            'transaction_type' => $tpl->transaction_type->value,
            'financial_account_id' => $tpl->financial_account_id,
            'counter_account_id' => $tpl->counter_account_id,
            'category_id' => $tpl->category_id,
            'default_amount' => $tpl->default_amount,
            'currency_code' => $tpl->currency_code,
            'payee' => $tpl->payee,
            'description' => $tpl->description,
            'notes' => $tpl->notes,
            'default_splits_json' => $tpl->default_splits_json,
            'default_tag_ids' => $tpl->default_tag_ids ?? [],
            'usage_count' => $tpl->usage_count,
            'last_used_at' => $tpl->last_used_at?->toIso8601String(),
        ];
    }
}
