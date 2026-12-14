<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Services;

use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Category;
use App\Domains\Expenses\Enums\ExpenseNature;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ExpenseAnalyticsService
{
    /**
     * @return array<string, mixed>
     */
    public function analyze(User $user, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $profile = $user->financialProfile;
        $baseCurrency = strtoupper($profile !== null ? $profile->base_currency_code : 'USD');

        $from = $dateFrom !== null && $dateFrom !== '' ? $dateFrom : Carbon::today()->startOfMonth()->toDateString();
        $to = $dateTo !== null && $dateTo !== '' ? $dateTo : Carbon::today()->endOfMonth()->toDateString();

        $expenseCategories = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('domain_type', CategoryDomainType::EXPENSE->value)
            ->get(['id', 'parent_id', 'name', 'ledger_account_id', 'icon_key', 'color_token']);

        $ledgerToCategory = [];
        foreach ($expenseCategories as $cat) {
            $ledgerToCategory[$cat->ledger_account_id] = $cat;
        }
        $expenseLedgerIds = array_keys($ledgerToCategory);

        $totalNetExpense = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        /** @var array<int, BigDecimal> $categoryTotals */
        $categoryTotals = [];
        /** @var array<int, BigDecimal> $dayOfWeekTotals */
        $dayOfWeekTotals = array_fill(1, 7, BigDecimal::zero()->toScale(4, RoundingMode::HalfUp));

        if ($expenseLedgerIds !== []) {
            $lines = DB::table('journal_lines as jl')
                ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
                ->where('jl.user_id', $user->id)
                ->whereIn('jl.ledger_account_id', $expenseLedgerIds)
                ->whereDate('je.entry_date', '>=', $from)
                ->whereDate('je.entry_date', '<=', $to)
                ->select(['jl.ledger_account_id', 'jl.debit_base_amount', 'jl.credit_base_amount', 'je.entry_date'])
                ->get();

            foreach ($lines as $line) {
                $net = BigDecimal::of((string) $line->debit_base_amount)
                    ->minus(BigDecimal::of((string) $line->credit_base_amount))
                    ->toScale(4, RoundingMode::HalfUp);

                $totalNetExpense = $totalNetExpense->plus($net)->toScale(4, RoundingMode::HalfUp);

                $cat = $ledgerToCategory[(int) $line->ledger_account_id] ?? null;
                if ($cat !== null) {
                    $categoryTotals[$cat->id] = ($categoryTotals[$cat->id] ?? BigDecimal::zero()->toScale(4, RoundingMode::HalfUp))
                        ->plus($net)
                        ->toScale(4, RoundingMode::HalfUp);
                }

                $dow = Carbon::parse((string) $line->entry_date)->dayOfWeekIso; // 1=Mon..7=Sun
                $dayOfWeekTotals[$dow] = $dayOfWeekTotals[$dow]->plus($net)->toScale(4, RoundingMode::HalfUp);
            }
        }

        // Breakdown by expense_nature & is_essential from expense_details (untagged expenses default to variable + essential)
        $natureTotals = [
            ExpenseNature::FIXED->value => BigDecimal::zero()->toScale(4, RoundingMode::HalfUp),
            ExpenseNature::VARIABLE->value => BigDecimal::zero()->toScale(4, RoundingMode::HalfUp),
            ExpenseNature::DISCRETIONARY->value => BigDecimal::zero()->toScale(4, RoundingMode::HalfUp),
        ];
        $essentialTotal = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $nonEssentialTotal = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $taggedTotal = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);

        $detailRows = DB::table('expense_details as ed')
            ->join('transactions as t', 't.id', '=', 'ed.transaction_id')
            ->where('ed.user_id', $user->id)
            ->where('t.status', TransactionStatus::POSTED->value)
            ->whereDate('t.transaction_date', '>=', $from)
            ->whereDate('t.transaction_date', '<=', $to)
            ->select(['ed.expense_nature', 'ed.is_essential', 'ed.personal_share_amount', 't.fx_rate_to_base', 't.transaction_type'])
            ->get();

        foreach ($detailRows as $row) {
            $amt = BigDecimal::of((string) $row->personal_share_amount)
                ->multipliedBy(BigDecimal::of((string) $row->fx_rate_to_base))
                ->toScale(4, RoundingMode::HalfUp);
            if ((string) $row->transaction_type === TransactionType::REFUND->value) {
                $amt = $amt->negated();
            }

            $nature = (string) $row->expense_nature;
            if (isset($natureTotals[$nature])) {
                $natureTotals[$nature] = $natureTotals[$nature]->plus($amt)->toScale(4, RoundingMode::HalfUp);
            }
            if ((bool) $row->is_essential) {
                $essentialTotal = $essentialTotal->plus($amt)->toScale(4, RoundingMode::HalfUp);
            } else {
                $nonEssentialTotal = $nonEssentialTotal->plus($amt)->toScale(4, RoundingMode::HalfUp);
            }
            $taggedTotal = $taggedTotal->plus($amt)->toScale(4, RoundingMode::HalfUp);
        }

        // Attribute untagged regular expense transactions to variable / essential so totals reconcile cleanly
        $untaggedDelta = $totalNetExpense->minus($taggedTotal)->toScale(4, RoundingMode::HalfUp);
        if ($untaggedDelta->isPositive()) {
            $natureTotals[ExpenseNature::VARIABLE->value] = $natureTotals[ExpenseNature::VARIABLE->value]->plus($untaggedDelta)->toScale(4, RoundingMode::HalfUp);
            $essentialTotal = $essentialTotal->plus($untaggedDelta)->toScale(4, RoundingMode::HalfUp);
        }

        $fromDate = Carbon::parse($from);
        $toDate = Carbon::parse($to);
        $daysInPeriod = max(1, (int) $fromDate->diffInDays($toDate) + 1);
        $dailyBurnRate = $totalNetExpense->isPositive()
            ? $totalNetExpense->dividedBy((string) $daysInPeriod, 4, RoundingMode::HalfUp)
            : BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $projectedEom = $dailyBurnRate->multipliedBy((string) $toDate->daysInMonth)->toScale(4, RoundingMode::HalfUp);

        $fixedEssentialBase = $natureTotals[ExpenseNature::FIXED->value];
        $fixedSharePct = $totalNetExpense->isPositive()
            ? $fixedEssentialBase->dividedBy($totalNetExpense, 6, RoundingMode::HalfUp)->multipliedBy('100')->toScale(2, RoundingMode::HalfUp)->__toString()
            : '0.00';

        $essentialSharePct = $totalNetExpense->isPositive()
            ? $essentialTotal->dividedBy($totalNetExpense, 6, RoundingMode::HalfUp)->multipliedBy('100')->toScale(2, RoundingMode::HalfUp)->__toString()
            : '0.00';

        $topCategories = [];
        foreach ($expenseCategories as $cat) {
            $amt = $categoryTotals[$cat->id] ?? BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            if (! $amt->isPositive()) {
                continue;
            }
            $share = $totalNetExpense->isPositive()
                ? $amt->dividedBy($totalNetExpense, 6, RoundingMode::HalfUp)->multipliedBy('100')->toScale(2, RoundingMode::HalfUp)->__toString()
                : '0.00';
            $topCategories[] = [
                'category_id' => $cat->id,
                'name' => $cat->name,
                'icon_key' => $cat->icon_key,
                'color_token' => $cat->color_token,
                'amount_base' => $amt->__toString(),
                'share_percent' => $share,
            ];
        }
        usort($topCategories, static fn (array $a, array $b): int => BigDecimal::of($b['amount_base'])->compareTo(BigDecimal::of($a['amount_base'])));

        $dayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
        $dayOfWeek = [];
        foreach ($dayNames as $iso => $label) {
            $dayOfWeek[] = [
                'day' => $label,
                'amount_base' => $dayOfWeekTotals[$iso]->__toString(),
            ];
        }

        return [
            'summary' => [
                'base_currency_code' => $baseCurrency,
                'date_from' => $from,
                'date_to' => $to,
                'total_net_expense_base' => $totalNetExpense->__toString(),
                'daily_burn_rate_base' => $dailyBurnRate->__toString(),
                'projected_eom_base' => $projectedEom->__toString(),
                'fixed_share_percent' => $fixedSharePct,
                'essential_share_percent' => $essentialSharePct,
                'essential_base' => $essentialTotal->__toString(),
                'non_essential_base' => $nonEssentialTotal->__toString(),
            ],
            'by_nature' => [
                ['nature' => 'fixed', 'amount_base' => $natureTotals['fixed']->__toString()],
                ['nature' => 'variable', 'amount_base' => $natureTotals['variable']->__toString()],
                ['nature' => 'discretionary', 'amount_base' => $natureTotals['discretionary']->__toString()],
            ],
            'top_categories' => array_slice($topCategories, 0, 12),
            'day_of_week' => $dayOfWeek,
        ];
    }
}
