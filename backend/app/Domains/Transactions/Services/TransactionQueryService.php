<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Services;

use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Models\TransactionSplit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class TransactionQueryService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     paginator: LengthAwarePaginator<int, Transaction>,
     *     summary: array{
     *         base_currency_code: string,
     *         total_inflow_base: string,
     *         total_outflow_base: string,
     *         net_flow_base: string,
     *         matched_count: int
     *     }
     * }
     */
    public function search(User $user, array $filters): array
    {
        $baseQuery = Transaction::query()
            ->withoutTenantScope()
            ->where('transactions.user_id', $user->id);

        $status = isset($filters['status']) && is_string($filters['status']) ? $filters['status'] : 'posted';
        if ($status === 'posted') {
            $baseQuery->where('transactions.status', TransactionStatus::POSTED->value);
        } elseif ($status === 'voided') {
            $baseQuery->where('transactions.status', TransactionStatus::VOIDED->value);
        }

        if (isset($filters['date_from']) && is_string($filters['date_from']) && $filters['date_from'] !== '') {
            $baseQuery->whereDate('transactions.transaction_date', '>=', $filters['date_from']);
        }
        if (isset($filters['date_to']) && is_string($filters['date_to']) && $filters['date_to'] !== '') {
            $baseQuery->whereDate('transactions.transaction_date', '<=', $filters['date_to']);
        }

        if (isset($filters['account_ids']) && is_array($filters['account_ids']) && $filters['account_ids'] !== []) {
            $accIds = array_values(array_map(intval(...), $filters['account_ids']));
            $baseQuery->where(function (Builder $q) use ($accIds): void {
                $q->whereIn('transactions.financial_account_id', $accIds)
                    ->orWhereIn('transactions.counter_account_id', $accIds);
            });
        }

        if (isset($filters['category_ids']) && is_array($filters['category_ids']) && $filters['category_ids'] !== []) {
            $expandedCatIds = $this->expandCategoryDescendants($user->id, array_values(array_map(intval(...), $filters['category_ids'])));
            $baseQuery->where(function (Builder $q) use ($expandedCatIds): void {
                $q->whereIn('transactions.category_id', $expandedCatIds)
                    ->orWhereExists(function ($sub) use ($expandedCatIds): void {
                        $sub->selectRaw('1')
                            ->from('transaction_splits')
                            ->whereColumn('transaction_splits.transaction_id', 'transactions.id')
                            ->whereIn('transaction_splits.category_id', $expandedCatIds);
                    });
            });
        }

        if (isset($filters['tag_ids']) && is_array($filters['tag_ids']) && $filters['tag_ids'] !== []) {
            $tagIds = array_values(array_map(intval(...), $filters['tag_ids']));
            $baseQuery->where(function (Builder $q) use ($tagIds, $user): void {
                $q->whereExists(function ($sub) use ($tagIds, $user): void {
                    $sub->selectRaw('1')
                        ->from('taggables')
                        ->where('taggables.user_id', $user->id)
                        ->where('taggables.taggable_type', Transaction::class)
                        ->whereColumn('taggables.taggable_id', 'transactions.id')
                        ->whereIn('taggables.tag_id', $tagIds);
                })->orWhereExists(function ($sub) use ($tagIds, $user): void {
                    $sub->selectRaw('1')
                        ->from('transaction_splits')
                        ->join('taggables', function ($join) use ($user): void {
                            $join->on('taggables.taggable_id', '=', 'transaction_splits.id')
                                ->where('taggables.taggable_type', '=', TransactionSplit::class)
                                ->where('taggables.user_id', '=', $user->id);
                        })
                        ->whereColumn('transaction_splits.transaction_id', 'transactions.id')
                        ->whereIn('taggables.tag_id', $tagIds);
                });
            });
        }

        if (isset($filters['types']) && is_array($filters['types']) && $filters['types'] !== []) {
            $types = array_values(array_map(strval(...), $filters['types']));
            $baseQuery->whereIn('transactions.transaction_type', $types);
        }

        if (isset($filters['amount_min']) && is_string($filters['amount_min']) && $filters['amount_min'] !== '') {
            $baseQuery->where('transactions.amount', '>=', $filters['amount_min']);
        }
        if (isset($filters['amount_max']) && is_string($filters['amount_max']) && $filters['amount_max'] !== '') {
            $baseQuery->where('transactions.amount', '<=', $filters['amount_max']);
        }

        if (array_key_exists('is_reconciled', $filters) && $filters['is_reconciled'] !== null && $filters['is_reconciled'] !== '') {
            $baseQuery->where('transactions.is_reconciled', filter_var($filters['is_reconciled'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('is_split', $filters) && $filters['is_split'] !== null && $filters['is_split'] !== '') {
            $baseQuery->where('transactions.is_split', filter_var($filters['is_split'], FILTER_VALIDATE_BOOLEAN));
        }

        if (isset($filters['currency_code']) && is_string($filters['currency_code']) && strlen(trim($filters['currency_code'])) === 3) {
            $baseQuery->where('transactions.currency_code', strtoupper(trim($filters['currency_code'])));
        }

        if (isset($filters['import_batch_id']) && is_numeric($filters['import_batch_id'])) {
            $baseQuery->where('transactions.import_batch_id', (int) $filters['import_batch_id']);
        }

        if (isset($filters['search']) && is_string($filters['search']) && trim($filters['search']) !== '') {
            $needle = '%'.mb_strtolower(trim($filters['search'])).'%';
            $baseQuery->where(function (Builder $q) use ($needle): void {
                $q->whereRaw('LOWER(transactions.description) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(COALESCE(transactions.payee, "")) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(COALESCE(transactions.notes, "")) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(COALESCE(transactions.reference_number, "")) LIKE ?', [$needle]);
            });
        }

        // Compute filtered summary (strictly excluding voided and transfers!)
        $summaryRows = (clone $baseQuery)
            ->where('transactions.status', TransactionStatus::POSTED->value)
            ->where('transactions.transaction_type', '!=', TransactionType::TRANSFER->value)
            ->groupBy('transactions.transaction_type')
            ->selectRaw('transactions.transaction_type as tx_type, COALESCE(SUM(transactions.base_amount), 0) as sum_base')
            ->get();

        $inflow = BigDecimal::zero();
        $outflow = BigDecimal::zero();
        $inflowTypes = [
            TransactionType::INCOME->value,
            TransactionType::REFUND->value,
            TransactionType::DEBT_RECEIPT->value,
            TransactionType::ASSET_DISPOSAL->value,
            TransactionType::INVESTMENT_SELL->value,
            TransactionType::INVESTMENT_INCOME->value,
        ];
        $outflowTypes = [
            TransactionType::EXPENSE->value,
            TransactionType::DEBT_REPAYMENT->value,
            TransactionType::ASSET_PURCHASE->value,
            TransactionType::INVESTMENT_BUY->value,
        ];

        foreach ($summaryRows as $row) {
            $txType = (string) $row->getAttribute('tx_type');
            $amt = BigDecimal::of((string) $row->getAttribute('sum_base'));
            if (in_array($txType, $inflowTypes, true)) {
                $inflow = $inflow->plus($amt);
            } elseif (in_array($txType, $outflowTypes, true)) {
                $outflow = $outflow->plus($amt);
            }
        }

        $allowedSort = ['transaction_date', 'amount', 'created_at'];
        $sortBy = isset($filters['sort_by']) && is_string($filters['sort_by']) && in_array($filters['sort_by'], $allowedSort, true)
            ? $filters['sort_by']
            : 'transaction_date';
        $sortDir = isset($filters['sort_dir']) && $filters['sort_dir'] === 'asc' ? 'asc' : 'desc';

        $perPage = isset($filters['per_page']) ? max(1, min(100, (int) $filters['per_page'])) : 25;
        $page = isset($filters['page']) ? max(1, (int) $filters['page']) : 1;

        $paginator = $baseQuery
            ->with(['financialAccount', 'counterAccount', 'category', 'tags', 'splits.category', 'splits.tags'])
            ->orderBy("transactions.{$sortBy}", $sortDir)
            ->orderByDesc('transactions.id')
            ->paginate($perPage, ['transactions.*'], 'page', $page);

        $baseCurrencyRaw = $user->financialProfile()->value('base_currency_code');
        $baseCurrencyCode = is_string($baseCurrencyRaw) && strlen($baseCurrencyRaw) === 3 ? $baseCurrencyRaw : 'USD';

        return [
            'paginator' => $paginator,
            'summary' => [
                'base_currency_code' => $baseCurrencyCode,
                'total_inflow_base' => (string) $inflow->toScale(4, RoundingMode::HalfUp),
                'total_outflow_base' => (string) $outflow->toScale(4, RoundingMode::HalfUp),
                'net_flow_base' => (string) $inflow->minus($outflow)->toScale(4, RoundingMode::HalfUp),
                'matched_count' => $paginator->total(),
            ],
        ];
    }

    /**
     * @param  list<int>  $seedIds
     * @return list<int>
     */
    private function expandCategoryDescendants(int $userId, array $seedIds): array
    {
        $all = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $userId)
            ->get(['id', 'parent_id']);

        $byParent = [];
        foreach ($all as $row) {
            if ($row->parent_id !== null) {
                $byParent[$row->parent_id][] = $row->id;
            }
        }

        $expanded = [];
        $queue = $seedIds;
        while ($queue !== []) {
            $curr = array_shift($queue);
            if (in_array($curr, $expanded, true)) {
                continue;
            }
            $expanded[] = $curr;
            foreach ($byParent[$curr] ?? [] as $kid) {
                $queue[] = $kid;
            }
        }

        return $expanded;
    }
}
