<?php

declare(strict_types=1);

namespace App\Domains\Reports\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Reports\DTOs\ReportFilterDto;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;

class IncomeExpenseReportService
{
    /**
     * @return array<string, mixed>
     */
    public function incomeStatement(User $user, ReportFilterDto $filter): array
    {
        $txns = $this->baseQuery($user, $filter)
            ->with('category')
            ->whereIn('transaction_type', [
                TransactionType::INCOME->value,
                TransactionType::EXPENSE->value,
                TransactionType::REFUND->value,
            ])
            ->get();

        $totalIncome = BigDecimal::zero();
        $totalExpenses = BigDecimal::zero();
        /** @var array<string, array{category_id: int|null, category_name: string, total: BigDecimal, count: int}> $incomeMap */
        $incomeMap = [];
        /** @var array<string, array{category_id: int|null, category_name: string, total: BigDecimal, count: int}> $expenseMap */
        $expenseMap = [];

        foreach ($txns as $tx) {
            $amt = BigDecimal::of((string) ($tx->base_currency_amount ?: $tx->amount));
            $catId = $tx->category_id;
            $catName = $tx->category?->name ?? 'Uncategorized';
            $key = (string) ($catId ?? 'none');

            if ($tx->transaction_type === TransactionType::INCOME) {
                $totalIncome = $totalIncome->plus($amt);
                $incomeMap[$key] ??= ['category_id' => $catId, 'category_name' => $catName, 'total' => BigDecimal::zero(), 'count' => 0];
                $incomeMap[$key]['total'] = $incomeMap[$key]['total']->plus($amt);
                $incomeMap[$key]['count']++;
            } elseif ($tx->transaction_type === TransactionType::EXPENSE) {
                $totalExpenses = $totalExpenses->plus($amt);
                $expenseMap[$key] ??= ['category_id' => $catId, 'category_name' => $catName, 'total' => BigDecimal::zero(), 'count' => 0];
                $expenseMap[$key]['total'] = $expenseMap[$key]['total']->plus($amt);
                $expenseMap[$key]['count']++;
            } elseif ($tx->transaction_type === TransactionType::REFUND) {
                $totalExpenses = $totalExpenses->minus($amt);
                $expenseMap[$key] ??= ['category_id' => $catId, 'category_name' => $catName, 'total' => BigDecimal::zero(), 'count' => 0];
                $expenseMap[$key]['total'] = $expenseMap[$key]['total']->minus($amt);
            }
        }

        if ($totalExpenses->isNegative()) {
            $totalExpenses = BigDecimal::zero();
        }

        $netSurplus = $totalIncome->minus($totalExpenses);
        $savingsRate = $totalIncome->isGreaterThan(0)
            ? $netSurplus->dividedBy($totalIncome, 4, RoundingMode::HalfUp)->multipliedBy(100)->toScale(2, RoundingMode::HalfUp)->__toString()
            : '0.00';

        return [
            'meta' => $filter->toMetaArray(),
            'summary' => [
                'total_income' => $totalIncome->toScale(2, RoundingMode::HalfUp)->__toString(),
                'total_expenses' => $totalExpenses->toScale(2, RoundingMode::HalfUp)->__toString(),
                'net_surplus' => $netSurplus->toScale(2, RoundingMode::HalfUp)->__toString(),
                'savings_rate_pct' => $savingsRate,
            ],
            'income_by_category' => $this->formatCategoryRows($incomeMap, $totalIncome),
            'expenses_by_category' => $this->formatCategoryRows($expenseMap, $totalExpenses),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function expenseBreakdown(User $user, ReportFilterDto $filter): array
    {
        $statement = $this->incomeStatement($user, $filter);

        $txns = $this->baseQuery($user, $filter)
            ->where('transaction_type', TransactionType::EXPENSE->value)
            ->get();

        /** @var array<string, array{merchant: string, total: BigDecimal, count: int}> $merchantMap */
        $merchantMap = [];
        foreach ($txns as $tx) {
            $merchant = trim((string) ($tx->counterparty_name ?: $tx->description ?: 'General Merchant'));
            $amt = BigDecimal::of((string) ($tx->base_currency_amount ?: $tx->amount));
            $merchantMap[$merchant] ??= ['merchant' => $merchant, 'total' => BigDecimal::zero(), 'count' => 0];
            $merchantMap[$merchant]['total'] = $merchantMap[$merchant]['total']->plus($amt);
            $merchantMap[$merchant]['count']++;
        }

        usort($merchantMap, static fn (array $a, array $b): int => $b['total']->compareTo($a['total']));

        $topMerchants = array_map(
            static fn (array $row): array => [
                'merchant' => $row['merchant'],
                'total' => $row['total']->toScale(2, RoundingMode::HalfUp)->__toString(),
                'count' => $row['count'],
            ],
            array_slice($merchantMap, 0, 10),
        );

        return [
            'meta' => $filter->toMetaArray(),
            'total_expenses' => $statement['summary']['total_expenses'],
            'by_category' => $statement['expenses_by_category'],
            'top_merchants' => $topMerchants,
        ];
    }

    /**
     * @return Builder<Transaction>
     */
    private function baseQuery(User $user, ReportFilterDto $filter): Builder
    {
        $query = Transaction::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('status', TransactionStatus::POSTED->value)
            ->whereDate('transaction_date', '>=', $filter->dateFrom->format('Y-m-d'))
            ->whereDate('transaction_date', '<=', $filter->dateTo->format('Y-m-d'));

        if ($filter->accountIds !== []) {
            $query->whereIn('financial_account_id', $filter->accountIds);
        }
        if ($filter->categoryIds !== []) {
            $query->whereIn('category_id', $filter->categoryIds);
        }

        return $query;
    }

    /**
     * @param  array<string, array{category_id: int|null, category_name: string, total: BigDecimal, count: int}>  $map
     * @return list<array{category_id: int|null, category_name: string, total: string, share_pct: string, count: int}>
     */
    private function formatCategoryRows(array $map, BigDecimal $grandTotal): array
    {
        $rows = array_values($map);
        usort($rows, static fn (array $a, array $b): int => $b['total']->compareTo($a['total']));

        return array_map(static function (array $row) use ($grandTotal): array {
            $share = $grandTotal->isGreaterThan(0)
                ? $row['total']->dividedBy($grandTotal, 4, RoundingMode::HalfUp)->multipliedBy(100)->toScale(2, RoundingMode::HalfUp)->__toString()
                : '0.00';

            return [
                'category_id' => $row['category_id'],
                'category_name' => $row['category_name'],
                'total' => $row['total']->toScale(2, RoundingMode::HalfUp)->__toString(),
                'share_pct' => $share,
                'count' => $row['count'],
            ];
        }, $rows);
    }
}
