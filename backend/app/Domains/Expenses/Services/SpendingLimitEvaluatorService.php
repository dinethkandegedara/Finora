<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Services;

use App\Domains\Categories\Models\Category;
use App\Domains\Expenses\Enums\ExpenseNature;
use App\Domains\Expenses\Enums\SpendingLimitPeriod;
use App\Domains\Expenses\Enums\SpendingLimitScope;
use App\Domains\Expenses\Models\SpendingLimit;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SpendingLimitEvaluatorService
{
    /**
     * @return array<string, mixed>
     */
    public function evaluate(User $user, SpendingLimit $limit): array
    {
        [$periodStart, $periodEnd] = $this->resolvePeriodWindow($limit->period_type);

        $spentDec = match ($limit->scope_type) {
            SpendingLimitScope::CATEGORY => $this->evaluateCategorySpend($user, $limit->category_id, $periodStart, $periodEnd),
            SpendingLimitScope::MERCHANT => $this->evaluateMerchantSpend($user, $limit->merchant_id, $periodStart, $periodEnd),
            SpendingLimitScope::TOTAL_DISCRETIONARY => $this->evaluateDiscretionarySpend($user, $periodStart, $periodEnd),
        };

        // Floor at 0.0000 after refunds
        if ($spentDec->isNegative()) {
            $spentDec = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        }

        $limitDec = BigDecimal::of($limit->limit_amount)->toScale(4, RoundingMode::HalfUp);
        $remainingDec = $limitDec->minus($spentDec)->toScale(4, RoundingMode::HalfUp);
        $utilPctDec = $limitDec->isPositive()
            ? $spentDec->dividedBy($limitDec, 6, RoundingMode::HalfUp)->multipliedBy('100')->toScale(2, RoundingMode::HalfUp)
            : BigDecimal::zero()->toScale(2, RoundingMode::HalfUp);

        $utilFloat = (float) $utilPctDec->__toString();
        $status = 'ok';
        if ($spentDec->isGreaterThan($limitDec)) {
            $status = 'exceeded';
        } elseif ($utilFloat >= $limit->warning_threshold_percent) {
            $status = 'warning';
        }

        return [
            'id' => $limit->id,
            'name' => $limit->name,
            'scope_type' => $limit->scope_type->value,
            'category_id' => $limit->category_id,
            'category_name' => $limit->relationLoaded('category') && $limit->category !== null ? $limit->category->name : null,
            'merchant_id' => $limit->merchant_id,
            'merchant_name' => $limit->relationLoaded('merchant') && $limit->merchant !== null ? $limit->merchant->name : null,
            'period_type' => $limit->period_type->value,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'currency_code' => $limit->currency_code,
            'limit_amount' => $limitDec->__toString(),
            'spent_amount' => $spentDec->__toString(),
            'remaining_amount' => $remainingDec->__toString(),
            'utilization_percent' => $utilPctDec->__toString(),
            'warning_threshold_percent' => $limit->warning_threshold_percent,
            'status' => $status,
            'is_active' => $limit->is_active,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolvePeriodWindow(SpendingLimitPeriod $period): array
    {
        $today = Carbon::today();

        return match ($period) {
            SpendingLimitPeriod::DAILY => [$today->toDateString(), $today->toDateString()],
            SpendingLimitPeriod::WEEKLY => [$today->copy()->startOfWeek()->toDateString(), $today->copy()->endOfWeek()->toDateString()],
            SpendingLimitPeriod::MONTHLY => [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()],
        };
    }

    private function evaluateCategorySpend(User $user, ?int $categoryId, string $from, string $to): BigDecimal
    {
        if ($categoryId === null) {
            return BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        }

        $ledgerIds = $this->collectDescendantLedgerIds($user->id, $categoryId);
        if ($ledgerIds === []) {
            return BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        }

        $row = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->where('jl.user_id', $user->id)
            ->whereIn('jl.ledger_account_id', $ledgerIds)
            ->whereDate('je.entry_date', '>=', $from)
            ->whereDate('je.entry_date', '<=', $to)
            ->selectRaw('COALESCE(SUM(jl.debit_base_amount - jl.credit_base_amount), 0) as net_spend')
            ->first();

        return BigDecimal::of((string) ($row->net_spend ?? '0'))->toScale(4, RoundingMode::HalfUp);
    }

    private function evaluateMerchantSpend(User $user, ?int $merchantId, string $from, string $to): BigDecimal
    {
        if ($merchantId === null) {
            return BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        }

        $row = DB::table('expense_details as ed')
            ->join('transactions as t', 't.id', '=', 'ed.transaction_id')
            ->where('ed.user_id', $user->id)
            ->where('ed.merchant_id', $merchantId)
            ->where('t.status', TransactionStatus::POSTED->value)
            ->whereDate('t.transaction_date', '>=', $from)
            ->whereDate('t.transaction_date', '<=', $to)
            ->selectRaw('COALESCE(SUM(CASE WHEN t.transaction_type = ? THEN -ed.personal_share_amount ELSE ed.personal_share_amount END), 0) as net_spend', [TransactionType::REFUND->value])
            ->first();

        return BigDecimal::of((string) ($row->net_spend ?? '0'))->toScale(4, RoundingMode::HalfUp);
    }

    private function evaluateDiscretionarySpend(User $user, string $from, string $to): BigDecimal
    {
        $row = DB::table('expense_details as ed')
            ->join('transactions as t', 't.id', '=', 'ed.transaction_id')
            ->where('ed.user_id', $user->id)
            ->where('ed.expense_nature', ExpenseNature::DISCRETIONARY->value)
            ->where('t.status', TransactionStatus::POSTED->value)
            ->whereDate('t.transaction_date', '>=', $from)
            ->whereDate('t.transaction_date', '<=', $to)
            ->selectRaw('COALESCE(SUM(CASE WHEN t.transaction_type = ? THEN -ed.personal_share_amount ELSE ed.personal_share_amount END), 0) as net_spend', [TransactionType::REFUND->value])
            ->first();

        return BigDecimal::of((string) ($row->net_spend ?? '0'))->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * @return list<int>
     */
    private function collectDescendantLedgerIds(int $userId, int $rootCategoryId): array
    {
        $all = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $userId)
            ->get(['id', 'parent_id', 'ledger_account_id']);

        $byParent = [];
        $ledgerById = [];
        foreach ($all as $c) {
            $ledgerById[$c->id] = $c->ledger_account_id;
            if ($c->parent_id !== null) {
                $byParent[$c->parent_id][] = $c->id;
            }
        }

        if (! isset($ledgerById[$rootCategoryId])) {
            return [];
        }

        $queue = [$rootCategoryId];
        $ledgerIds = [];
        while ($queue !== []) {
            $curr = array_shift($queue);
            if (isset($ledgerById[$curr])) {
                $ledgerIds[] = $ledgerById[$curr];
            }
            foreach ($byParent[$curr] ?? [] as $childId) {
                $queue[] = $childId;
            }
        }

        return array_values(array_unique($ledgerIds));
    }
}
