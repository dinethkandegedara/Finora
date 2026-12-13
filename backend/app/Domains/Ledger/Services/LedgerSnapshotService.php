<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Models\JournalEntry;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Domains\Ledger\Models\LedgerBalanceSnapshot;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class LedgerSnapshotService
{
    public function syncFromEntry(JournalEntry $entry): void
    {
        $entry->loadMissing('lines');
        $accountIds = $entry->lines->pluck('ledger_account_id')->unique()->values()->all();

        if ($accountIds === []) {
            return;
        }

        $fromMonth = substr($entry->entry_date, 0, 7);

        foreach ($accountIds as $accountId) {
            $this->rebuildAccountSnapshots($entry->user_id, (int) $accountId, $fromMonth);
        }
    }

    public function rebuildSnapshotsForUser(User $user): void
    {
        $accountIds = LedgerAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->pluck('id')
            ->all();

        LedgerBalanceSnapshot::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->delete();

        foreach ($accountIds as $accountId) {
            $this->rebuildAccountSnapshots($user->id, (int) $accountId, null);
        }
    }

    public function rebuildAccountSnapshots(int $userId, int $ledgerAccountId, ?string $fromMonth = null): void
    {
        /** @var LedgerAccount|null $account */
        $account = LedgerAccount::query()->withoutTenantScope()->find($ledgerAccountId);
        if ($account === null || $account->user_id !== $userId) {
            return;
        }

        $rows = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->where('jl.user_id', $userId)
            ->where('jl.ledger_account_id', $ledgerAccountId)
            ->selectRaw('LEFT(je.entry_date, 7) as period_month')
            ->selectRaw('SUM(jl.debit_native_amount) as dr_native')
            ->selectRaw('SUM(jl.credit_native_amount) as cr_native')
            ->selectRaw('SUM(jl.debit_base_amount) as dr_base')
            ->selectRaw('SUM(jl.credit_base_amount) as cr_base')
            ->groupByRaw('LEFT(je.entry_date, 7)')
            ->orderByRaw('LEFT(je.entry_date, 7) ASC')
            ->get();

        $isDebitNormal = $account->normal_balance === NormalBalance::DEBIT;
        $runningNative = BigDecimal::zero();
        $runningBase = BigDecimal::zero();

        foreach ($rows as $row) {
            $month = (string) $row->period_month;
            $drNative = BigDecimal::of((string) ($row->dr_native ?? '0'));
            $crNative = BigDecimal::of((string) ($row->cr_native ?? '0'));
            $drBase = BigDecimal::of((string) ($row->dr_base ?? '0'));
            $crBase = BigDecimal::of((string) ($row->cr_base ?? '0'));

            $deltaNative = $isDebitNormal ? $drNative->minus($crNative) : $crNative->minus($drNative);
            $deltaBase = $isDebitNormal ? $drBase->minus($crBase) : $crBase->minus($drBase);

            $runningNative = $runningNative->plus($deltaNative);
            $runningBase = $runningBase->plus($deltaBase);

            if ($fromMonth !== null && $month < $fromMonth) {
                continue;
            }

            LedgerBalanceSnapshot::query()->withoutTenantScope()->updateOrCreate(
                [
                    'user_id' => $userId,
                    'ledger_account_id' => $ledgerAccountId,
                    'period_month' => $month,
                ],
                [
                    'debit_native_total' => (string) $drNative->toScale(4, RoundingMode::HalfUp),
                    'credit_native_total' => (string) $crNative->toScale(4, RoundingMode::HalfUp),
                    'debit_base_total' => (string) $drBase->toScale(4, RoundingMode::HalfUp),
                    'credit_base_total' => (string) $crBase->toScale(4, RoundingMode::HalfUp),
                    'closing_native_balance' => (string) $runningNative->toScale(4, RoundingMode::HalfUp),
                    'closing_base_balance' => (string) $runningBase->toScale(4, RoundingMode::HalfUp),
                ],
            );
        }
    }
}
