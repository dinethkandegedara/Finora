<?php

declare(strict_types=1);

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Identity\Services\UserProvisioningService;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Ledger\Models\JournalEntry;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\LedgerInvariantAssertions;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('creates bank, credit card, foreign-currency, and zero-balance accounts with exact opening balance equity postings', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Account Owner',
        'email' => 'acc-crud@example.com',
        'password' => 'StrongPass#2026!',
        'base_currency_code' => 'LKR',
    ]);
    $token = $user->createToken('Browser')->plainTextToken;

    // 1. Bank account with LKR 150,000.00 opening balance
    $bankRes = $this->withToken($token)
        ->withHeader('Idempotency-Key', 'create-bank-1')
        ->postJson('/api/v1/financial-accounts', [
            'name' => 'Commercial Savings',
            'account_type' => 'savings',
            'currency_code' => 'LKR',
            'opening_balance' => '150000.00',
            'opening_balance_date' => '2026-12-01',
        ]);
    $bankRes->assertCreated()
        ->assertJsonPath('data.current_balance', '150000.0000')
        ->assertJsonPath('data.has_ledger_entries', true);

    // Idempotent replay does NOT create a second account
    $this->withToken($token)
        ->withHeader('Idempotency-Key', 'create-bank-1')
        ->postJson('/api/v1/financial-accounts', [
            'name' => 'Commercial Savings',
            'account_type' => 'savings',
            'currency_code' => 'LKR',
            'opening_balance' => '150000.00',
            'opening_balance_date' => '2026-12-01',
        ])->assertCreated()
        ->assertHeader('X-Idempotent-Replay', 'true');

    $this->flushHeaders();

    // 2. Credit card with LKR 25,000.00 existing balance (liability normal credit)
    $this->withToken($token)->postJson('/api/v1/financial-accounts', [
        'name' => 'Visa Platinum',
        'account_type' => 'credit_card',
        'currency_code' => 'LKR',
        'opening_balance' => '25000.00',
        'opening_balance_date' => '2026-12-01',
    ])->assertCreated()
        ->assertJsonPath('data.current_balance', '25000.0000');

    // 3. Foreign USD account with FX snapshot (100 USD @ 300 LKR)
    ExchangeRate::query()->create([
        'user_id' => null, 'from_currency_code' => 'USD', 'to_currency_code' => 'LKR', 'rate' => '300.0000000000', 'rate_date' => '2026-12-01', 'source' => 'system_feed',
    ]);
    $this->withToken($token)->postJson('/api/v1/financial-accounts', [
        'name' => 'USD Wise Account',
        'account_type' => 'foreign_currency',
        'currency_code' => 'USD',
        'opening_balance' => '100.00',
        'opening_balance_date' => '2026-12-01',
    ])->assertCreated()
        ->assertJsonPath('data.current_balance', '100.0000');

    // 4. Zero-balance cash wallet -> creates NO journal entry
    $entriesBeforeZero = JournalEntry::query()->withoutTenantScope()->count();
    $this->withToken($token)->postJson('/api/v1/financial-accounts', [
        'name' => 'Empty Cash Pouch',
        'account_type' => 'cash',
        'currency_code' => 'LKR',
        'opening_balance' => '0.00',
        'opening_balance_date' => '2026-12-01',
    ])->assertCreated()
        ->assertJsonPath('data.current_balance', '0.0000')
        ->assertJsonPath('data.has_ledger_entries', false);

    expect(JournalEntry::query()->withoutTenantScope()->count())->toBe($entriesBeforeZero)
        ->and(FinancialAccount::query()->withoutTenantScope()->where('user_id', $user->id)->count())->toBe(4);

    // 5. Attempting to change currency on bank account with postings -> 422 ACCOUNT_IMMUTABLE_PROPERTY
    $bankId = (int) $bankRes->json('data.id');
    $this->withToken($token)->patchJson('/api/v1/financial-accounts/'.$bankId, [
        'currency_code' => 'USD',
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'ACCOUNT_IMMUTABLE_PROPERTY');

    // Verify 0.0000 ledger & snapshot drift
    LedgerInvariantAssertions::assertLedgerBalanced($user);
    LedgerInvariantAssertions::assertTrialBalanceZeroDrift($user);
    LedgerInvariantAssertions::assertSnapshotsMatchLiveLedger($user);
});

it('denies cross-tenant access to financial accounts', function (): void {
    $prov = app(UserProvisioningService::class);
    $userA = $prov->provision(['name' => 'A', 'email' => 'acc-a@example.com', 'password' => 'StrongPass#2026!']);
    $userB = $prov->provision(['name' => 'B', 'email' => 'acc-b@example.com', 'password' => 'StrongPass#2026!']);

    $accA = FinancialAccount::factory()->create(['user_id' => $userA->id, 'currency_code' => 'USD']);
    $tokenB = $userB->createToken('B')->plainTextToken;

    $this->withToken($tokenB)->getJson('/api/v1/financial-accounts/'.$accA->id)->assertStatus(404);
    $this->withToken($tokenB)->patchJson('/api/v1/financial-accounts/'.$accA->id, ['name' => 'Hijacked'])->assertStatus(404);
});
