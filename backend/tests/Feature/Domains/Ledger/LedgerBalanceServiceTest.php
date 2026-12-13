<?php

declare(strict_types=1);

use App\Domains\Identity\Services\UserProvisioningService;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\LedgerAccountType;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Domains\Ledger\Models\LedgerBalanceSnapshot;
use App\Domains\Ledger\Services\LedgerBalanceService;
use App\Domains\Ledger\Services\LedgerPostingService;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('computes point-in-time balances, Trial Balance zero-drift, and recalculates snapshots on backdated entries', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Balance User',
        'email' => 'bal@example.com',
        'password' => 'StrongPass#2026!',
        'base_currency_code' => 'USD',
    ]);

    $cash = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $user->id, 'code' => 'AS-1', 'name' => 'Cash', 'account_type' => LedgerAccountType::ASSET, 'normal_balance' => NormalBalance::DEBIT, 'currency_code' => 'USD',
    ]);
    $salary = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $user->id, 'code' => 'IN-1', 'name' => 'Salary', 'account_type' => LedgerAccountType::INCOME, 'normal_balance' => NormalBalance::CREDIT, 'currency_code' => 'USD',
    ]);
    $rent = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $user->id, 'code' => 'EX-1', 'name' => 'Rent', 'account_type' => LedgerAccountType::EXPENSE, 'normal_balance' => NormalBalance::DEBIT, 'currency_code' => 'USD',
    ]);

    $posting = app(LedgerPostingService::class);
    $balanceService = app(LedgerBalanceService::class);

    // Post Dec 05 rent first ($400)
    $posting->post($user, new JournalPostingDraft('2026-12-05', 'Dec Rent', 'transaction', 1, [
        new JournalLineDraft($rent->id, NormalBalance::DEBIT, '400.00', 'USD'),
        new JournalLineDraft($cash->id, NormalBalance::CREDIT, '400.00', 'USD'),
    ]));

    // Backdated Nov 28 salary ($1,000) -> MUST update both 2026-11 AND 2026-12 closing snapshots!
    $posting->post($user, new JournalPostingDraft('2026-11-28', 'Nov Salary', 'transaction', 2, [
        new JournalLineDraft($cash->id, NormalBalance::DEBIT, '1000.00', 'USD'),
        new JournalLineDraft($salary->id, NormalBalance::CREDIT, '1000.00', 'USD'),
    ]));

    // Point-in-time on Nov 30: Cash = 1000.0000, Salary = 1000.0000 (credit-normal positive)
    expect($balanceService->getBalanceAsOf($user, $cash, '2026-11-30')->baseBalance)->toBe('1000.0000')
        ->and($balanceService->getBalanceAsOf($user, $salary, '2026-11-30')->baseBalance)->toBe('1000.0000')
        ->and($balanceService->getBalanceAsOf($user, $cash, '2026-12-31')->baseBalance)->toBe('600.0000');

    // Snapshot for 2026-12 closing cash must equal 600.0000
    $decSnap = LedgerBalanceSnapshot::query()
        ->withoutTenantScope()
        ->where('ledger_account_id', $cash->id)
        ->where('period_month', '2026-12')
        ->first();
    expect($decSnap?->closing_base_balance)->toBe('600.0000');

    // Trial Balance zero drift
    $tb = $balanceService->getTrialBalance($user);
    expect($tb->isBalanced)->toBeTrue()
        ->and($tb->differenceBase)->toBe('0.0000')
        ->and($tb->totalDebitsBase)->toBe('1400.0000')
        ->and($tb->totalCreditsBase)->toBe('1400.0000');
});

it('exposes /api/v1/ledger/entries with strict cross-tenant isolation', function (): void {
    $prov = app(UserProvisioningService::class);
    $userA = $prov->provision(['name' => 'A', 'email' => 'insp-a@example.com', 'password' => 'StrongPass#2026!', 'base_currency_code' => 'USD']);
    $userB = $prov->provision(['name' => 'B', 'email' => 'insp-b@example.com', 'password' => 'StrongPass#2026!', 'base_currency_code' => 'USD']);

    $c = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $userA->id, 'code' => 'C', 'name' => 'Cash', 'account_type' => LedgerAccountType::ASSET, 'normal_balance' => NormalBalance::DEBIT, 'currency_code' => 'USD',
    ]);
    $i = LedgerAccount::query()->withoutTenantScope()->create([
        'user_id' => $userA->id, 'code' => 'I', 'name' => 'Inc', 'account_type' => LedgerAccountType::INCOME, 'normal_balance' => NormalBalance::CREDIT, 'currency_code' => 'USD',
    ]);

    $entry = app(LedgerPostingService::class)->post($userA, new JournalPostingDraft('2026-12-14', 'Bonus', 'transaction', 9, [
        new JournalLineDraft($c->id, NormalBalance::DEBIT, '250.00', 'USD'),
        new JournalLineDraft($i->id, NormalBalance::CREDIT, '250.00', 'USD'),
    ]));

    $tokenA = $userA->createToken('A')->plainTextToken;
    $tokenB = $userB->createToken('B')->plainTextToken;

    $this->withToken($tokenA)
        ->getJson('/api/v1/ledger/entries/'.$entry->id)
        ->assertOk()
        ->assertJsonPath('data.entry_number', $entry->entry_number)
        ->assertJsonPath('data.totals.debit_base', '250.0000')
        ->assertJsonPath('data.totals.credit_base', '250.0000');

    // User B cannot view User A's journal entry
    $this->app->make('auth')->forgetGuards();
    $this->withToken($tokenB)
        ->getJson('/api/v1/ledger/entries/'.$entry->id)
        ->assertStatus(404);
});
