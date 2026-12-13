<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Ledger\Models\JournalEntry;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\LedgerInvariantAssertions;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

function createUserForTransfer(string $baseCurrency = 'LKR'): User
{
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => $baseCurrency]);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    return $user;
}

it('posts same-currency transfers, optional transfer fees, and credit card bill payments with zero ledger drift', function (): void {
    $user = createUserForTransfer('LKR');
    $accountService = app(AccountManagementService::class);

    $bank = $accountService->create($user, [
        'name' => 'Main Bank',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'LKR',
        'opening_balance' => '100000.0000',
        'opening_balance_date' => '2026-12-01',
    ]);

    $savings = $accountService->create($user, [
        'name' => 'Emergency Savings',
        'account_type' => AccountType::SAVINGS->value,
        'currency_code' => 'LKR',
        'opening_balance' => '20000.0000',
        'opening_balance_date' => '2026-12-01',
    ]);

    $cc = $accountService->create($user, [
        'name' => 'Visa Platinum',
        'account_type' => AccountType::CREDIT_CARD->value,
        'currency_code' => 'LKR',
        'opening_balance' => '30000.0000',
        'opening_balance_date' => '2026-12-01',
    ]);

    $this->actingAs($user);

    // 1. Same-currency transfer with fee + idempotency replay
    $transferPayload = [
        'from_account_id' => $bank->id,
        'to_account_id' => $savings->id,
        'source_amount' => '15000.0000',
        'fee_amount' => '250.0000',
        'entry_date' => '2026-12-05',
        'description' => 'Monthly savings sweep',
    ];

    $res1 = $this->withHeader('Idempotency-Key', 'trf-same-1')
        ->postJson('/api/v1/financial-accounts/transfers', $transferPayload)
        ->assertCreated()
        ->assertJsonPath('data.from_account.current_balance', '84750.0000')
        ->assertJsonPath('data.to_account.current_balance', '35000.0000');

    // Replay returns identical journal entry without double posting
    $res2 = $this->withHeader('Idempotency-Key', 'trf-same-1')
        ->postJson('/api/v1/financial-accounts/transfers', $transferPayload)
        ->assertCreated()
        ->assertHeader('X-Idempotent-Replay', 'true');

    expect($res2->json('data.journal_entry.id'))->toBe($res1->json('data.journal_entry.id'));
    $this->flushHeaders();

    // 2. Credit Card bill payment (Bank -> Credit Card reduces both Bank asset and CC liability debt)
    $this->postJson('/api/v1/financial-accounts/transfers', [
        'from_account_id' => $bank->id,
        'to_account_id' => $cc->id,
        'source_amount' => '10000.0000',
        'entry_date' => '2026-12-06',
        'description' => 'Visa bill payment',
    ])
        ->assertCreated()
        ->assertJsonPath('data.from_account.current_balance', '74750.0000')
        ->assertJsonPath('data.to_account.current_balance', '20000.0000');

    LedgerInvariantAssertions::assertLedgerBalanced($user);
    LedgerInvariantAssertions::assertTrialBalanceZeroDrift($user);
});

it('handles cross-currency USD->LKR and non-base EUR->USD transfers with automatic FX variance balancing', function (): void {
    $user = createUserForTransfer('LKR');
    $accountService = app(AccountManagementService::class);

    ExchangeRate::query()->create([
        'user_id' => $user->id,
        'from_currency_code' => 'USD',
        'to_currency_code' => 'LKR',
        'rate' => '300.0000000000',
        'rate_date' => '2026-12-01',
        'source' => 'manual',
    ]);
    ExchangeRate::query()->create([
        'user_id' => $user->id,
        'from_currency_code' => 'EUR',
        'to_currency_code' => 'LKR',
        'rate' => '330.0000000000',
        'rate_date' => '2026-12-01',
        'source' => 'manual',
    ]);

    $usdAccount = $accountService->create($user, [
        'name' => 'USD Payoneer',
        'account_type' => AccountType::FOREIGN_CURRENCY->value,
        'currency_code' => 'USD',
        'opening_balance' => '1000.0000',
        'opening_balance_date' => '2026-12-01',
    ]);
    $eurAccount = $accountService->create($user, [
        'name' => 'EUR Wise',
        'account_type' => AccountType::FOREIGN_CURRENCY->value,
        'currency_code' => 'EUR',
        'opening_balance' => '500.0000',
        'opening_balance_date' => '2026-12-01',
    ]);
    $lkrAccount = $accountService->create($user, [
        'name' => 'LKR Bank',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'LKR',
        'opening_balance' => '50000.0000',
        'opening_balance_date' => '2026-12-01',
    ]);

    $this->actingAs($user);

    // USD -> LKR with explicit destination amount (200 USD -> 61,000 LKR)
    $this->postJson('/api/v1/financial-accounts/transfers', [
        'from_account_id' => $usdAccount->id,
        'to_account_id' => $lkrAccount->id,
        'source_amount' => '200.0000',
        'destination_amount' => '61000.0000',
        'entry_date' => '2026-12-08',
    ])
        ->assertCreated()
        ->assertJsonPath('data.from_account.current_balance', '800.0000')
        ->assertJsonPath('data.to_account.current_balance', '111000.0000');

    // EUR -> USD on LKR base where EUR 100 = 33,000 LKR and USD 108 = 32,400 LKR -> 600 LKR FX variance auto-posted
    $res = $this->postJson('/api/v1/financial-accounts/transfers', [
        'from_account_id' => $eurAccount->id,
        'to_account_id' => $usdAccount->id,
        'source_amount' => '100.0000',
        'destination_amount' => '108.0000',
        'entry_date' => '2026-12-09',
    ])
        ->assertCreated()
        ->assertJsonPath('data.from_account.current_balance', '400.0000')
        ->assertJsonPath('data.to_account.current_balance', '908.0000');

    $entryId = (int) $res->json('data.journal_entry.id');
    $entry = JournalEntry::query()->withoutTenantScope()->with('lines.ledgerAccount')->findOrFail($entryId);
    $fxLine = $entry->lines->first(
        fn ($line): bool => $line->ledgerAccount?->system_key === SystemLedgerKey::FX_REALIZED_VARIANCE->value,
    );

    expect($fxLine)->not->toBeNull();
    expect($fxLine->debit_base_amount)->toBe('600.0000');

    LedgerInvariantAssertions::assertLedgerBalanced($user);
    LedgerInvariantAssertions::assertTrialBalanceZeroDrift($user);
});

it('rejects self-transfers, archived accounts, and cross-tenant account IDs', function (): void {
    $userA = createUserForTransfer('USD');
    $userB = createUserForTransfer('USD');
    $accountService = app(AccountManagementService::class);

    $accA1 = $accountService->create($userA, [
        'name' => 'A Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '500.0000',
    ]);
    $accA2 = $accountService->create($userA, [
        'name' => 'A Archived',
        'account_type' => AccountType::SAVINGS->value,
        'currency_code' => 'USD',
        'opening_balance' => '0.0000',
    ]);
    $accA2->update(['is_archived' => true, 'archived_at' => now()]);

    $accB = $accountService->create($userB, [
        'name' => 'B Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '500.0000',
    ]);

    $this->actingAs($userA);

    // Self transfer
    $this->postJson('/api/v1/financial-accounts/transfers', [
        'from_account_id' => $accA1->id,
        'to_account_id' => $accA1->id,
        'source_amount' => '50.0000',
        'entry_date' => '2026-12-10',
    ])->assertUnprocessable();

    // Archived account
    $this->postJson('/api/v1/financial-accounts/transfers', [
        'from_account_id' => $accA1->id,
        'to_account_id' => $accA2->id,
        'source_amount' => '50.0000',
        'entry_date' => '2026-12-10',
    ])->assertUnprocessable();

    // Cross-tenant account
    $this->postJson('/api/v1/financial-accounts/transfers', [
        'from_account_id' => $accA1->id,
        'to_account_id' => $accB->id,
        'source_amount' => '50.0000',
        'entry_date' => '2026-12-10',
    ])->assertNotFound();
});
