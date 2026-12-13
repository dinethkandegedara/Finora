<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Ledger\DTOs\LedgerBalanceDto;
use App\Domains\Ledger\DTOs\LedgerPeriodDto;
use App\Domains\Ledger\DTOs\TrialBalanceDto;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Models\LedgerAccount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class LedgerBalanceService
{
    public function getBalanceAsOf(User $user, LedgerAccount $account, ?string $asOfDate = null): LedgerBalanceDto
    {
        $query = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->where('jl.user_id', $user->id)
            ->where('jl.ledger_account_id', $account->id);

        if ($asOfDate !== null) {
            $query->where('je.entry_date', '<=', $asOfDate);
        }

        $row = $query->selectRaw('COALESCE(SUM(jl.debit_native_amount), 0) as dr_native')
            ->selectRaw('COALESCE(SUM(jl.credit_native_amount), 0) as cr_native')
            ->selectRaw('COALESCE(SUM(jl.debit_base_amount), 0) as dr_base')
            ->selectRaw('COALESCE(SUM(jl.credit_base_amount), 0) as cr_base')
            ->first();

        $drNative = BigDecimal::of((string) ($row->dr_native ?? '0'))->toScale(4, RoundingMode::HalfUp);
        $crNative = BigDecimal::of((string) ($row->cr_native ?? '0'))->toScale(4, RoundingMode::HalfUp);
        $drBase = BigDecimal::of((string) ($row->dr_base ?? '0'))->toScale(4, RoundingMode::HalfUp);
        $crBase = BigDecimal::of((string) ($row->cr_base ?? '0'))->toScale(4, RoundingMode::HalfUp);

        $isDebitNormal = $account->normal_balance === NormalBalance::DEBIT;
        $nativeBalance = ($isDebitNormal ? $drNative->minus($crNative) : $crNative->minus($drNative))
            ->toScale(4, RoundingMode::HalfUp);
        $baseBalance = ($isDebitNormal ? $drBase->minus($crBase) : $crBase->minus($drBase))
            ->toScale(4, RoundingMode::HalfUp);

        return new LedgerBalanceDto(
            ledgerAccountId: $account->id,
            currencyCode: $account->currency_code,
            debitNativeTotal: (string) $drNative,
            creditNativeTotal: (string) $crNative,
            nativeBalance: (string) $nativeBalance,
            debitBaseTotal: (string) $drBase,
            creditBaseTotal: (string) $crBase,
            baseBalance: (string) $baseBalance,
            asOfDate: $asOfDate,
        );
    }

    public function getPeriodActivity(User $user, LedgerAccount $account, string $fromDate, string $toDate): LedgerPeriodDto
    {
        $row = DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'je.id', '=', 'jl.journal_entry_id')
            ->where('jl.user_id', $user->id)
            ->where('jl.ledger_account_id', $account->id)
            ->whereBetween('je.entry_date', [$fromDate, $toDate])
            ->selectRaw('COALESCE(SUM(jl.debit_native_amount), 0) as dr_native')
            ->selectRaw('COALESCE(SUM(jl.credit_native_amount), 0) as cr_native')
            ->selectRaw('COALESCE(SUM(jl.debit_base_amount), 0) as dr_base')
            ->selectRaw('COALESCE(SUM(jl.credit_base_amount), 0) as cr_base')
            ->first();

        $drNative = BigDecimal::of((string) ($row->dr_native ?? '0'))->toScale(4, RoundingMode::HalfUp);
        $crNative = BigDecimal::of((string) ($row->cr_native ?? '0'))->toScale(4, RoundingMode::HalfUp);
        $drBase = BigDecimal::of((string) ($row->dr_base ?? '0'))->toScale(4, RoundingMode::HalfUp);
        $crBase = BigDecimal::of((string) ($row->cr_base ?? '0'))->toScale(4, RoundingMode::HalfUp);

        $isDebitNormal = $account->normal_balance === NormalBalance::DEBIT;
        $netNative = ($isDebitNormal ? $drNative->minus($crNative) : $crNative->minus($drNative))
            ->toScale(4, RoundingMode::HalfUp);
        $netBase = ($isDebitNormal ? $drBase->minus($crBase) : $crBase->minus($drBase))
            ->toScale(4, RoundingMode::HalfUp);

        return new LedgerPeriodDto(
            ledgerAccountId: $account->id,
            fromDate: $fromDate,
            toDate: $toDate,
            debitNativeTotal: (string) $drNative,
            creditNativeTotal: (string) $crNative,
            netNativeChange: (string) $netNative,
            debitBaseTotal: (string) $drBase,
            creditBaseTotal: (string) $crBase,
            netBaseChange: (string) $netBase,
        );
    }

    public function getTrialBalance(User $user, ?string $asOfDate = null): TrialBalanceDto
    {
        $accounts = LedgerAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->orderBy('code')
            ->get();

        $balances = [];
        $totalDr = BigDecimal::zero();
        $totalCr = BigDecimal::zero();

        foreach ($accounts as $account) {
            $bal = $this->getBalanceAsOf($user, $account, $asOfDate);
            $balances[] = $bal;
            $totalDr = $totalDr->plus(BigDecimal::of($bal->debitBaseTotal));
            $totalCr = $totalCr->plus(BigDecimal::of($bal->creditBaseTotal));
        }

        $diff = $totalDr->minus($totalCr)->toScale(4, RoundingMode::HalfUp);

        return new TrialBalanceDto(
            asOfDate: $asOfDate,
            totalDebitsBase: (string) $totalDr->toScale(4, RoundingMode::HalfUp),
            totalCreditsBase: (string) $totalCr->toScale(4, RoundingMode::HalfUp),
            differenceBase: (string) $diff,
            isBalanced: $diff->isZero(),
            accounts: $balances,
        );
    }
}
