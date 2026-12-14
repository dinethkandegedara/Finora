<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Transactions\DTOs\CreateTransactionDto;
use App\Domains\Transactions\DTOs\TransactionSplitDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Http\Requests\ListTransactionsRequest;
use App\Domains\Transactions\Http\Requests\StoreTransactionRequest;
use App\Domains\Transactions\Http\Requests\UpdateTransactionRequest;
use App\Domains\Transactions\Http\Requests\VoidTransactionRequest;
use App\Domains\Transactions\Http\Resources\TransactionResource;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Models\TransactionRevision;
use App\Domains\Transactions\Services\TransactionMutationService;
use App\Domains\Transactions\Services\TransactionPostingService;
use App\Domains\Transactions\Services\TransactionQueryService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TransactionController
{
    public function __construct(
        private readonly TransactionPostingService $postingService,
        private readonly TransactionMutationService $mutationService,
        private readonly TransactionQueryService $queryService,
    ) {}

    public function index(ListTransactionsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $this->queryService->search($user, $request->validated());
        $paginator = $result['paginator'];

        return ApiResponder::ok(
            TransactionResource::collection($paginator->items())->resolve($request),
            [
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
                'summary' => $result['summary'],
            ],
        );
    }

    public function store(StoreTransactionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validated();

        $splits = [];
        if (isset($v['splits']) && is_array($v['splits'])) {
            foreach ($v['splits'] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $rowTags = isset($row['tag_ids']) && is_array($row['tag_ids'])
                    ? array_values(array_map(intval(...), $row['tag_ids']))
                    : [];
                $splits[] = new TransactionSplitDto(
                    categoryId: (int) $row['category_id'],
                    amount: (string) $row['amount'],
                    memo: isset($row['memo']) && is_string($row['memo']) ? $row['memo'] : null,
                    tagIds: $rowTags,
                );
            }
        }

        $tagIds = isset($v['tag_ids']) && is_array($v['tag_ids'])
            ? array_values(array_map(intval(...), $v['tag_ids']))
            : [];

        $txn = $this->postingService->create($user, new CreateTransactionDto(
            transactionType: TransactionType::from((string) $v['transaction_type']),
            financialAccountId: (int) $v['financial_account_id'],
            transactionDate: (string) $v['transaction_date'],
            amount: (string) $v['amount'],
            description: (string) $v['description'],
            counterAccountId: isset($v['counter_account_id']) ? (int) $v['counter_account_id'] : null,
            categoryId: isset($v['category_id']) ? (int) $v['category_id'] : null,
            parentTransactionId: isset($v['parent_transaction_id']) ? (int) $v['parent_transaction_id'] : null,
            payee: isset($v['payee']) && is_string($v['payee']) ? $v['payee'] : null,
            notes: isset($v['notes']) && is_string($v['notes']) ? $v['notes'] : null,
            referenceNumber: isset($v['reference_number']) && is_string($v['reference_number']) ? $v['reference_number'] : null,
            fxRateOverride: isset($v['fx_rate_override']) && is_string($v['fx_rate_override']) ? $v['fx_rate_override'] : null,
            destinationAmount: isset($v['destination_amount']) && is_string($v['destination_amount']) ? $v['destination_amount'] : null,
            feeAmount: isset($v['fee_amount']) && is_string($v['fee_amount']) ? $v['fee_amount'] : null,
            adjustmentDirection: isset($v['adjustment_direction']) && is_string($v['adjustment_direction']) ? $v['adjustment_direction'] : null,
            isSplit: (bool) ($v['is_split'] ?? false),
            splits: $splits,
            tagIds: $tagIds,
            autoCategorize: (bool) ($v['auto_categorize'] ?? false),
        ));

        return ApiResponder::created((new TransactionResource($txn))->resolve($request));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        /** @var Transaction|null $txn */
        $txn = Transaction::query()
            ->withoutTenantScope()
            ->with(['financialAccount', 'counterAccount', 'category', 'tags', 'splits.category', 'splits.tags', 'journalEntry.lines'])
            ->find($id);

        if ($txn === null || Gate::denies('view', $txn)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'The requested transaction was not found.', 404);
        }

        return ApiResponder::ok((new TransactionResource($txn))->resolve($request));
    }

    public function update(UpdateTransactionRequest $request, int $id): JsonResponse
    {
        /** @var Transaction|null $txn */
        $txn = Transaction::query()->withoutTenantScope()->find($id);
        if ($txn === null || Gate::denies('update', $txn)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'The requested transaction was not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        $updated = $this->mutationService->update($user, $txn, $request->validated());

        return ApiResponder::ok((new TransactionResource($updated))->resolve($request));
    }

    public function void(VoidTransactionRequest $request, int $id): JsonResponse
    {
        /** @var Transaction|null $txn */
        $txn = Transaction::query()->withoutTenantScope()->find($id);
        if ($txn === null || Gate::denies('void', $txn)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'The requested transaction was not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        $voided = $this->mutationService->void(
            $user,
            $txn,
            (string) $validated['reason'],
            (bool) ($validated['confirm_reconciled_override'] ?? false),
        );

        return ApiResponder::ok((new TransactionResource($voided))->resolve($request));
    }

    public function revisions(int $id): JsonResponse
    {
        /** @var Transaction|null $txn */
        $txn = Transaction::query()->withoutTenantScope()->find($id);
        if ($txn === null || Gate::denies('view', $txn)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'The requested transaction was not found.', 404);
        }

        $revisions = TransactionRevision::query()
            ->withoutTenantScope()
            ->where('transaction_id', $txn->id)
            ->orderBy('revision_number')
            ->get();

        $payload = [];
        foreach ($revisions as $rev) {
            $payload[] = [
                'id' => $rev->id,
                'revision_number' => $rev->revision_number,
                'action' => $rev->action,
                'previous_journal_entry_id' => $rev->previous_journal_entry_id,
                'new_journal_entry_id' => $rev->new_journal_entry_id,
                'snapshot_before' => $rev->snapshot_before,
                'snapshot_after' => $rev->snapshot_after,
                'change_reason' => $rev->change_reason,
                'created_at' => $rev->created_at->toIso8601String(),
            ];
        }

        return ApiResponder::ok($payload);
    }
}
