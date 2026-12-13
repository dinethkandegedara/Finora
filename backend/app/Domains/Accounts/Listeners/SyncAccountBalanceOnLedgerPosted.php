<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Listeners;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Accounts\Services\AccountSummaryService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Events\JournalEntryPosted;
use App\Domains\Ledger\Services\LedgerBalanceService;

class SyncAccountBalanceOnLedgerPosted
{
    public function __construct(
        private readonly LedgerBalanceService $balanceService,
        private readonly AccountSummaryService $summaryService,
    ) {}

    public function handle(JournalEntryPosted $event): void
    {
        $entry = $event->entry;
        $entry->loadMissing('lines');

        $ledgerAccountIds = $entry->lines->pluck('ledger_account_id')->unique()->values()->all();
        if ($ledgerAccountIds === []) {
            return;
        }

        /** @var User|null $user */
        $user = User::query()->find($entry->user_id);
        if ($user === null) {
            return;
        }

        $accounts = FinancialAccount::query()
            ->withoutTenantScope()
            ->with('ledgerAccount')
            ->where('user_id', $entry->user_id)
            ->whereIn('ledger_account_id', $ledgerAccountIds)
            ->get();

        foreach ($accounts as $account) {
            $balance = $this->balanceService->getBalanceAsOf($user, $account->ledgerAccount);
            $account->forceFill(['current_balance' => $balance->nativeBalance])->save();
        }

        $this->summaryService->invalidateForUser($entry->user_id);
    }
}
