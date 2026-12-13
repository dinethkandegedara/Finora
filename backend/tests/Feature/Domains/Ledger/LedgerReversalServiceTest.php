<?php

declare(strict_types=1);

use App\Domains\Identity\Services\UserProvisioningService;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\JournalEntryStatus;
use App\Domains\Ledger\Enums\LedgerAccountType;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Exceptions\JournalAlreadyReversedException;
use App\Domains\Ledger\Exceptions\UnbalancedJournalException;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Ledger\Models\JournalEntry;
use App\Domains\Ledger\Models\JournalLine;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Domains\Ledger\Services\LedgerPostingService;
use App\Domains\Ledger\Services\LedgerReversalService;
use Brick\Math\BigDecimal;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('reverses a foreign-currency entry with frozen historical FX rate leaving 0.0000 net impact and rejects double reversal', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Reversal User',
        'email' => 'rev@example.com',
        'password' => 'StrongPass#2026!',
        'base_currency_code' => 'LKR',
    ]);

    $bankLkr = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $user->id, 'code' => 'BANK', 'name' => 'Bank', 'account_type' => LedgerAccountType::ASSET, 'normal_balance' => NormalBalance::DEBIT, 'currency_code' => 'LKR',
    ]);
    $usdExp = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $user->id, 'code' => 'EXP', 'name' => 'Cloud', 'account_type' => LedgerAccountType::EXPENSE, 'normal_balance' => NormalBalance::DEBIT, 'currency_code' => 'USD',
    ]);

    ExchangeRate::query()->create([
        'user_id' => null, 'from_currency_code' => 'USD', 'to_currency_code' => 'LKR', 'rate' => '300.0000000000', 'rate_date' => '2026-12-01', 'source' => 'system_feed',
    ]);

    $posting = app(LedgerPostingService::class);
    $reversalService = app(LedgerReversalService::class);

    $original = $posting->post($user, new JournalPostingDraft('2026-12-01', 'Cloud bill', 'transaction', 1, [
        new JournalLineDraft($usdExp->id, NormalBalance::DEBIT, '50.00', 'USD'),
        new JournalLineDraft($bankLkr->id, NormalBalance::CREDIT, '15000.00', 'LKR'),
    ]));

    // FX rate changes drastically on Dec 10 — reversal MUST still zero out exact historical 15,000 LKR!
    ExchangeRate::query()->create([
        'user_id' => null, 'from_currency_code' => 'USD', 'to_currency_code' => 'LKR', 'rate' => '350.0000000000', 'rate_date' => '2026-12-10', 'source' => 'system_feed',
    ]);

    $reversal = $reversalService->reverse($user, $original, 'Duplicate charge', '2026-12-10');

    $original->refresh();
    expect($original->status)->toBe(JournalEntryStatus::REVERSED)
        ->and($original->reversed_by_entry_id)->toBe($reversal->id)
        ->and($reversal->reversal_of_entry_id)->toBe($original->id);

    // Net base balance on every account MUST equal 0.0000
    foreach ([$bankLkr->id, $usdExp->id] as $accId) {
        $lines = JournalLine::query()->withoutTenantScope()->where('ledger_account_id', $accId)->get();
        $net = BigDecimal::zero();
        foreach ($lines as $l) {
            $net = $net->plus(BigDecimal::of($l->debit_base_amount))->minus(BigDecimal::of($l->credit_base_amount));
        }
        expect($net->isZero())->toBeTrue();
    }

    // Second reversal fails with 409 JournalAlreadyReversedException
    expect(fn () => $reversalService->reverse($user, $original, 'Again'))->toThrow(JournalAlreadyReversedException::class);
});

it('rolls back reverseAndReplace atomically when replacement is unbalanced and denies cross-tenant reversals', function (): void {
    $prov = app(UserProvisioningService::class);
    $userA = $prov->provision(['name' => 'A', 'email' => 'rev-a@example.com', 'password' => 'StrongPass#2026!', 'base_currency_code' => 'USD']);
    $userB = $prov->provision(['name' => 'B', 'email' => 'rev-b@example.com', 'password' => 'StrongPass#2026!', 'base_currency_code' => 'USD']);

    $cash = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $userA->id, 'code' => 'C1', 'name' => 'Cash', 'account_type' => LedgerAccountType::ASSET, 'normal_balance' => NormalBalance::DEBIT, 'currency_code' => 'USD',
    ]);
    $exp = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $userA->id, 'code' => 'E1', 'name' => 'Exp', 'account_type' => LedgerAccountType::EXPENSE, 'normal_balance' => NormalBalance::DEBIT, 'currency_code' => 'USD',
    ]);

    $original = app(LedgerPostingService::class)->post($userA, new JournalPostingDraft('2026-12-14', 'Initial', 'transaction', 2, [
        new JournalLineDraft($exp->id, NormalBalance::DEBIT, '100.00', 'USD'),
        new JournalLineDraft($cash->id, NormalBalance::CREDIT, '100.00', 'USD'),
    ]));

    $reversalService = app(LedgerReversalService::class);

    // Cross-tenant denial
    expect(fn () => $reversalService->reverse($userB, $original, 'Hack'))->toThrow(AuthorizationException::class);

    // Atomic rollback if replacement is unbalanced
    expect(fn () => $reversalService->reverseAndReplace(
        $userA,
        $original,
        new JournalPostingDraft('2026-12-14', 'Broken edit', 'transaction', 2, [
            new JournalLineDraft($exp->id, NormalBalance::DEBIT, '120.00', 'USD'),
            new JournalLineDraft($cash->id, NormalBalance::CREDIT, '100.00', 'USD'),
        ]),
        'Edit amount',
    ))->toThrow(UnbalancedJournalException::class);

    $original->refresh();
    expect($original->status)->toBe(JournalEntryStatus::POSTED)
        ->and(JournalEntry::query()->withoutTenantScope()->count())->toBe(1);
});
