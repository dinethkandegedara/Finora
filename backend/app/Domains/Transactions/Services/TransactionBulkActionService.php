<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Services;

use App\Domains\Categories\Models\Tag;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TransactionBulkActionService
{
    public function __construct(
        private readonly TransactionMutationService $mutationService,
    ) {}

    /**
     * @param  list<int>  $transactionIds
     * @return Collection<int, Transaction>
     */
    public function loadOwnedTransactionsOrFail(User $user, array $transactionIds): Collection
    {
        $uniqueIds = array_values(array_unique(array_map(intval(...), $transactionIds)));
        if ($uniqueIds === [] || count($uniqueIds) > 200) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Select between 1 and 200 transactions for a bulk action.',
                422,
                ['transaction_ids' => ['Must contain between 1 and 200 IDs.']],
            );
        }

        $rows = Transaction::query()
            ->withoutTenantScope()
            ->with(['financialAccount', 'category', 'tags'])
            ->where('user_id', $user->id)
            ->whereIn('id', $uniqueIds)
            ->get();

        if ($rows->count() !== count($uniqueIds)) {
            throw new FinoraDomainException(
                ErrorCode::CROSS_TENANT_FORBIDDEN,
                'One or more selected transactions do not exist or do not belong to your workspace.',
                403,
            );
        }

        return $rows;
    }

    /**
     * @param  list<int>  $transactionIds
     */
    public function recategorize(User $user, array $transactionIds, int $categoryId): int
    {
        $rows = $this->loadOwnedTransactionsOrFail($user, $transactionIds);

        return DB::transaction(function () use ($user, $rows, $categoryId): int {
            $count = 0;
            foreach ($rows as $txn) {
                if (
                    $txn->status === TransactionStatus::VOIDED
                    || $txn->is_split
                    || $txn->transaction_type === TransactionType::TRANSFER
                    || $txn->transaction_type === TransactionType::ADJUSTMENT
                ) {
                    continue;
                }

                $this->mutationService->update($user, $txn, [
                    'category_id' => $categoryId,
                    'change_reason' => 'Bulk recategorization',
                ]);
                $count++;
            }

            return $count;
        });
    }

    /**
     * @param  list<int>  $transactionIds
     * @param  list<int>  $tagIds
     */
    public function modifyTags(User $user, array $transactionIds, array $tagIds, bool $add): int
    {
        $rows = $this->loadOwnedTransactionsOrFail($user, $transactionIds);
        $uniqueTagIds = array_values(array_unique(array_map(intval(...), $tagIds)));

        $ownedTags = Tag::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->whereIn('id', $uniqueTagIds)
            ->count();

        if ($ownedTags !== count($uniqueTagIds)) {
            throw new FinoraDomainException(ErrorCode::CROSS_TENANT_FORBIDDEN, 'Invalid tag selection.', 422);
        }

        return DB::transaction(function () use ($user, $rows, $uniqueTagIds, $add): int {
            foreach ($rows as $txn) {
                $existing = $txn->tags->pluck('id')->map(intval(...))->all();
                $next = $add
                    ? array_values(array_unique(array_merge($existing, $uniqueTagIds)))
                    : array_values(array_diff($existing, $uniqueTagIds));
                $txn->syncUserTags($user, $next);
            }

            return $rows->count();
        });
    }

    /**
     * @param  list<int>  $transactionIds
     */
    public function voidAll(User $user, array $transactionIds, string $reason, bool $confirmReconciled = false): int
    {
        $rows = $this->loadOwnedTransactionsOrFail($user, $transactionIds);

        return DB::transaction(function () use ($user, $rows, $reason, $confirmReconciled): int {
            $count = 0;
            foreach ($rows as $txn) {
                if ($txn->status === TransactionStatus::VOIDED) {
                    continue;
                }
                $this->mutationService->void($user, $txn, $reason, $confirmReconciled);
                $count++;
            }

            return $count;
        });
    }

    /**
     * Builds RFC-4180 CSV with formula-injection neutralization.
     *
     * @param  list<int>  $transactionIds
     */
    public function buildCsvExport(User $user, array $transactionIds): string
    {
        $rows = $this->loadOwnedTransactionsOrFail($user, $transactionIds)
            ->sortByDesc('transaction_date');

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new FinoraDomainException(ErrorCode::INTERNAL_ERROR, 'Unable to allocate CSV export buffer.', 500);
        }

        fputcsv($stream, [
            'Date',
            'Type',
            'Status',
            'Account',
            'Category',
            'Payee',
            'Description',
            'Amount',
            'Currency',
            'Base Amount',
            'Base Currency',
            'Notes',
        ]);

        foreach ($rows as $txn) {
            fputcsv($stream, [
                $txn->transaction_date->toDateString(),
                $txn->transaction_type->value,
                $txn->status->value,
                self::neutralizeCsvCell($txn->financialAccount->name),
                self::neutralizeCsvCell($txn->category !== null ? $txn->category->name : ($txn->is_split ? 'Split' : '')),
                self::neutralizeCsvCell($txn->payee ?? ''),
                self::neutralizeCsvCell($txn->description),
                $txn->amount,
                $txn->currency_code,
                $txn->base_amount,
                $txn->base_currency_code,
                self::neutralizeCsvCell($txn->notes ?? ''),
            ]);
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return is_string($csv) ? $csv : '';
    }

    public static function neutralizeCsvCell(string $value): string
    {
        if ($value !== '' && preg_match('/^[=+\-@\t\r]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}
