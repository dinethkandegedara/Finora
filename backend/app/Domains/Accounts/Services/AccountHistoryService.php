<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Services;

use App\Domains\Accounts\Enums\ReconciliationStatus;
use App\Domains\Accounts\Models\AccountReconciliationItem;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Models\JournalLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AccountHistoryService
{
    /**
     * @return array{
     *     currency_code: string,
     *     range: string,
     *     from_date: string,
     *     to_date: string,
     *     points: list<array{date: string, balance: string}>
     * }
     */
    public function getHistory(
        User $user,
        FinancialAccount $account,
        string $range = '30d',
        ?string $fromDate = null,
        ?string $toDate = null,
    ): array {
        $end = $toDate !== null ? Carbon::parse($toDate)->startOfDay() : Carbon::today();
        $start = match ($range) {
            '90d' => $end->copy()->subDays(89),
            '1y' => $end->copy()->subDays(364),
            'custom' => $fromDate !== null ? Carbon::parse($fromDate)->startOfDay() : $end->copy()->subDays(29),
            default => $end->copy()->subDays(29),
        };

        if ($start->greaterThan($end)) {
            $start = $end->copy()->subDays(29);
        }

        if ($start->diffInDays($end) > 730) {
            $start = $end->copy()->subDays(730);
        }

        $startStr = $start->toDateString();
        $endStr = $end->toDateString();
        $isCreditNormal = $account->account_type->ledgerAccountType()->normalBalance() === NormalBalance::CREDIT;

        /** @var object{total_debit: string|null, total_credit: string|null}|null $prior */
        $prior = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.user_id', $user->id)
            ->where('journal_lines.ledger_account_id', $account->ledger_account_id)
            ->whereDate('journal_entries.entry_date', '<', $startStr)
            ->selectRaw('COALESCE(SUM(journal_lines.debit_native_amount), 0) as total_debit, COALESCE(SUM(journal_lines.credit_native_amount), 0) as total_credit')
            ->first();

        $priorDebit = BigDecimal::of($prior !== null && $prior->total_debit !== null ? (string) $prior->total_debit : '0.0000');
        $priorCredit = BigDecimal::of($prior !== null && $prior->total_credit !== null ? (string) $prior->total_credit : '0.0000');
        $running = $isCreditNormal ? $priorCredit->minus($priorDebit) : $priorDebit->minus($priorCredit);

        $dailyRows = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.user_id', $user->id)
            ->where('journal_lines.ledger_account_id', $account->ledger_account_id)
            ->whereDate('journal_entries.entry_date', '>=', $startStr)
            ->whereDate('journal_entries.entry_date', '<=', $endStr)
            ->groupBy('journal_entries.entry_date')
            ->orderBy('journal_entries.entry_date')
            ->selectRaw('journal_entries.entry_date as entry_date, COALESCE(SUM(journal_lines.debit_native_amount), 0) as total_debit, COALESCE(SUM(journal_lines.credit_native_amount), 0) as total_credit')
            ->get();

        /** @var array<string, BigDecimal> $deltaByDate */
        $deltaByDate = [];
        foreach ($dailyRows as $row) {
            $dateKey = substr((string) $row->entry_date, 0, 10);
            $d = BigDecimal::of((string) $row->total_debit);
            $c = BigDecimal::of((string) $row->total_credit);
            $deltaByDate[$dateKey] = $isCreditNormal ? $c->minus($d) : $d->minus($c);
        }

        $points = [];
        $cursor = $start->copy();
        while ($cursor->lessThanOrEqualTo($end)) {
            $dateKey = $cursor->toDateString();
            if (isset($deltaByDate[$dateKey])) {
                $running = $running->plus($deltaByDate[$dateKey]);
            }

            $points[] = [
                'date' => $dateKey,
                'balance' => (string) $running->toScale(4, RoundingMode::HalfUp),
            ];

            $cursor->addDay();
        }

        return [
            'currency_code' => $account->currency_code,
            'range' => $range,
            'from_date' => $startStr,
            'to_date' => $endStr,
            'points' => $points,
        ];
    }

    /**
     * @return array{
     *     items: list<array<string, mixed>>,
     *     pagination: array{current_page: int, per_page: int, total: int, last_page: int}
     * }
     */
    public function getLedgerLines(
        User $user,
        FinancialAccount $account,
        int $perPage = 25,
        int $page = 1,
    ): array {
        $perPage = max(1, min(100, $perPage));
        $page = max(1, $page);
        $isCreditNormal = $account->account_type->ledgerAccountType()->normalBalance() === NormalBalance::CREDIT;

        $reconciledLineIds = AccountReconciliationItem::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('is_cleared', true)
            ->whereHas('reconciliation', function ($query) use ($account): void {
                $query->withoutTenantScope()
                    ->where('financial_account_id', $account->id)
                    ->where('status', ReconciliationStatus::COMPLETED->value);
            })
            ->pluck('journal_line_id')
            ->all();
        $reconciledLookup = array_flip($reconciledLineIds);

        $lines = JournalLine::query()
            ->withoutTenantScope()
            ->select('journal_lines.*')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->with('journalEntry')
            ->where('journal_lines.user_id', $user->id)
            ->where('journal_lines.ledger_account_id', $account->ledger_account_id)
            ->orderBy('journal_entries.entry_date', 'asc')
            ->orderBy('journal_lines.id', 'asc')
            ->get();

        $running = BigDecimal::zero();
        $computed = [];
        foreach ($lines as $line) {
            $debit = BigDecimal::of($line->debit_native_amount);
            $credit = BigDecimal::of($line->credit_native_amount);
            $delta = $isCreditNormal ? $credit->minus($debit) : $debit->minus($credit);
            $running = $running->plus($delta);

            $computed[] = [
                'journal_line_id' => $line->id,
                'journal_entry_id' => $line->journal_entry_id,
                'entry_number' => $line->journalEntry->entry_number,
                'entry_date' => substr((string) $line->journalEntry->entry_date, 0, 10),
                'description' => $line->journalEntry->description,
                'source_type' => $line->journalEntry->source_type,
                'memo' => $line->memo,
                'debit_native_amount' => $line->debit_native_amount,
                'credit_native_amount' => $line->credit_native_amount,
                'signed_delta' => (string) $delta->toScale(4, RoundingMode::HalfUp),
                'running_balance' => (string) $running->toScale(4, RoundingMode::HalfUp),
                'currency_code' => $line->currency_code,
                'is_reconciled' => isset($reconciledLookup[$line->id]),
            ];
        }

        $reversed = array_reverse($computed);
        $total = count($reversed);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;
        $slice = array_slice($reversed, $offset, $perPage);

        return [
            'items' => $slice,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
            ],
        ];
    }
}
