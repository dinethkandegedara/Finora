<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Http\Controllers;

use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Expenses\Enums\ExpenseNature;
use App\Domains\Expenses\Enums\SharedSplitStatus;
use App\Domains\Expenses\Models\SharedExpenseSplit;
use App\Domains\Expenses\Services\ExpenseReimbursementService;
use App\Domains\Expenses\Services\SharedExpenseService;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SharedExpenseController
{
    public function __construct(
        private readonly SharedExpenseService $sharedExpenseService,
        private readonly ExpenseReimbursementService $reimbursementService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = SharedExpenseSplit::query()
            ->withoutTenantScope()
            ->with(['transaction.category', 'transaction.financialAccount'])
            ->where('user_id', $user->id)
            ->orderByDesc('created_at');

        if (is_string($request->query('status')) && $request->query('status') !== '' && $request->query('status') !== 'all') {
            $query->where('status', $request->query('status'));
        }
        if (is_string($request->query('participant')) && $request->query('participant') !== '') {
            $query->where('participant_name', 'like', '%'.$request->query('participant').'%');
        }

        $splits = $query->get()->map(fn (SharedExpenseSplit $s): array => $this->serializeSplit($s))->values()->all();

        return ApiResponder::ok([
            'summary' => $this->reimbursementService->receivablesSummary($user),
            'splits' => $splits,
        ]);
    }

    public function receivablesSummary(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponder::ok($this->reimbursementService->receivablesSummary($user));
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'financial_account_id' => ['required', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('user_id', $user->id)
                    ->where('domain_type', CategoryDomainType::EXPENSE->value),
            ],
            'merchant_id' => ['nullable', 'integer', Rule::exists('merchants', 'id')->where('user_id', $user->id)],
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'total_amount' => ['required', 'numeric', 'min:0.0001'],
            'description' => ['required', 'string', 'max:255'],
            'payee' => ['nullable', 'string', 'max:140'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'expense_nature' => ['sometimes', 'string', Rule::in(ExpenseNature::values())],
            'is_essential' => ['sometimes', 'boolean'],
            'is_business_activity' => ['sometimes', 'boolean'],
            'is_tax_relevant' => ['sometimes', 'boolean'],
            'split_mode' => ['required', 'string', 'in:equal_split,percentage_split,exact_amounts,full_reimbursable'],
            'include_self' => ['sometimes', 'boolean'],
            'personal_share_amount' => ['nullable', 'numeric', 'min:0'],
            'personal_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'participants' => ['required', 'array', 'min:1'],
            'participants.*.participant_name' => ['required', 'string', 'max:120'],
            'participants.*.participant_contact' => ['nullable', 'string', 'max:160'],
            'participants.*.share_amount' => ['nullable', 'numeric', 'min:0.0001'],
            'participants.*.share_percent' => ['nullable', 'numeric', 'min:0.01', 'max:100'],
            'participants.*.due_date' => ['nullable', 'date_format:Y-m-d'],
            'participants.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $res = $this->sharedExpenseService->create($user, $v);

        return ApiResponder::created([
            'transaction_id' => $res['transaction']->id,
            'personal_share_amount' => $res['expense_detail']->personal_share_amount,
            'reimbursable_share_amount' => $res['expense_detail']->reimbursable_share_amount,
            'splits' => array_map(
                fn (SharedExpenseSplit $s): array => $this->serializeSplit($s->load(['transaction.category', 'transaction.financialAccount'])),
                $res['splits'],
            ),
        ]);
    }

    public function reimburse(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'financial_account_id' => ['required', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'received_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:255'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.shared_expense_split_id' => [
                'required',
                'integer',
                Rule::exists('shared_expense_splits', 'id')->where('user_id', $user->id),
            ],
            'allocations.*.amount' => ['required', 'numeric', 'min:0.0001'],
        ]);

        $res = $this->reimbursementService->recordReimbursement($user, $v);

        return ApiResponder::created([
            'transaction_id' => $res['transaction']->id,
            'updated_splits' => array_map(
                fn (SharedExpenseSplit $s): array => $this->serializeSplit($s->load(['transaction.category', 'transaction.financialAccount'])),
                $res['updated_splits'],
            ),
        ]);
    }

    public function forgive(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var SharedExpenseSplit|null $split */
        $split = SharedExpenseSplit::query()->withoutTenantScope()->where('user_id', $user->id)->find($id);
        if ($split === null) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Shared expense split not found.', 404);
        }

        $v = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $this->sharedExpenseService->forgive(
            $user,
            $split,
            isset($v['reason']) && is_string($v['reason']) ? $v['reason'] : null,
        );

        return ApiResponder::ok($this->serializeSplit($updated->load(['transaction.category', 'transaction.financialAccount'])));
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSplit(SharedExpenseSplit $s): array
    {
        $remaining = BigDecimal::of($s->share_amount)
            ->minus(BigDecimal::of($s->reimbursed_amount))
            ->toScale(4, RoundingMode::HalfUp)
            ->__toString();

        return [
            'id' => $s->id,
            'transaction_id' => $s->transaction_id,
            'transaction_date' => $s->relationLoaded('transaction') ? $s->transaction->transaction_date->toDateString() : null,
            'description' => $s->relationLoaded('transaction') ? $s->transaction->description : null,
            'currency_code' => $s->relationLoaded('transaction') ? $s->transaction->currency_code : null,
            'category_name' => $s->relationLoaded('transaction') && $s->transaction->relationLoaded('category') && $s->transaction->category !== null
                ? $s->transaction->category->name
                : null,
            'participant_name' => $s->participant_name,
            'participant_contact' => $s->participant_contact,
            'share_amount' => $s->share_amount,
            'reimbursed_amount' => $s->reimbursed_amount,
            'remaining_amount' => $s->status === SharedSplitStatus::FORGIVEN ? '0.0000' : $remaining,
            'base_share_amount' => $s->base_share_amount,
            'status' => $s->status->value,
            'due_date' => $s->due_date?->toDateString(),
            'notes' => $s->notes,
        ];
    }
}
