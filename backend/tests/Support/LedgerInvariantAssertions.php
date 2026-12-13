<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Models\JournalEntry;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Domains\Ledger\Models\LedgerBalanceSnapshot;
use App\Domains\Ledger\Services\LedgerBalanceService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class LedgerInvariantAssertions
{
    public static function assertLedgerBalanced(User $user): void
    {
        $entries = JournalEntry::query()
            ->withoutTenantScope()
            ->with('lines')
            ->where('user_id', $user->id)
            ->get();

        foreach ($entries as $entry) {
            $dr = BigDecimal::zero();
            $cr = BigDecimal::zero();

            foreach ($entry->lines as $line) {
                $dr = $dr->plus(BigDecimal::of($line->debit_base_amount));
                $cr = $cr->plus(BigDecimal::of($line->credit_base_amount));
            }

            $diff = $dr->minus($cr)->toScale(4, RoundingMode::HalfUp);
            expect((string) $diff)->toBe('0.0000', "Journal entry {$entry->entry_number} drifted by {$diff}");
        }
    }

    public static function assertTrialBalanceZeroDrift(User $user, ?string $asOfDate = null): void
    {
        $tb = app(LedgerBalanceService::class)->getTrialBalance($user, $asOfDate);

        expect($tb->isBalanced)->toBeTrue()
            ->and($tb->differenceBase)->toBe('0.0000')
            ->and($tb->totalDebitsBase)->toBe($tb->totalCreditsBase);
    }

    public static function assertSnapshotsMatchLiveLedger(User $user): void
    {
        $balanceService = app(LedgerBalanceService::class);
        $accounts = LedgerAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->get();

        foreach ($accounts as $account) {
            /** @var LedgerBalanceSnapshot|null $latestSnap */
            $latestSnap = LedgerBalanceSnapshot::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->where('ledger_account_id', $account->id)
                ->orderByDesc('period_month')
                ->first();

            if ($latestSnap === null) {
                continue;
            }

            $live = $balanceService->getBalanceAsOf($user, $account);
            expect($latestSnap->closing_base_balance)->toBe($live->baseBalance)
                ->and($latestSnap->closing_native_balance)->toBe($live->nativeBalance);
        }
    }
}
