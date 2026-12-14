<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Transactions\Models\Transaction;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\LedgerInvariantAssertions;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('handles metadata-only edit, monetary reverseAndReplace edit, voiding, reconciled lock, and revision trail with zero drift', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    $accService = app(AccountManagementService::class);
    $catService = app(CategoryManagementService::class);

    $bank = $accService->create($user, [
        'name' => 'Bank', 'account_type' => AccountType::BANK->value, 'currency_code' => 'USD', 'opening_balance' => '1000.0000', 'opening_balance_date' => '2026-12-01',
    ]);
    $food = $catService->create($user, ['name' => 'Food', 'domain_type' => CategoryDomainType::EXPENSE->value]);

    $this->actingAs($user);

    $created = $this->postJson('/api/v1/transactions', [
        'transaction_type' => 'expense',
        'financial_account_id' => $bank->id,
        'category_id' => $food->id,
        'transaction_date' => '2026-12-05',
        'amount' => '100.0000',
        'description' => 'Dinner',
    ])->assertCreated();

    $txnId = (int) $created->json('data.id');
    $origJournalId = (int) $created->json('data.journal_entry_id');
    expect($bank->refresh()->current_balance)->toBe('900.0000');

    // 1. Metadata-only edit does NOT churn journal_entry_id
    $this->patchJson("/api/v1/transactions/{$txnId}", [
        'notes' => 'Birthday dinner',
        'change_reason' => 'Added note',
    ])
        ->assertOk()
        ->assertJsonPath('data.journal_entry_id', $origJournalId)
        ->assertJsonPath('data.notes', 'Birthday dinner');

    // 2. Monetary edit reverses old journal & posts replacement -> balance 1000 - 150 = 850
    $edited = $this->patchJson("/api/v1/transactions/{$txnId}", [
        'amount' => '150.0000',
        'change_reason' => 'Corrected receipt total',
    ])->assertOk();

    expect((int) $edited->json('data.journal_entry_id'))->not->toBe($origJournalId);
    expect($bank->refresh()->current_balance)->toBe('850.0000');

    // 3. Reconciled guard blocks void without confirm_reconciled_override
    Transaction::query()->withoutTenantScope()->whereKey($txnId)->update(['is_reconciled' => true]);
    $this->postJson("/api/v1/transactions/{$txnId}/void", ['reason' => 'Entered twice'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'RECONCILED_TRANSACTION_LOCKED');

    // 4. Void with explicit override restores bank balance to 1000.0000
    $this->postJson("/api/v1/transactions/{$txnId}/void", [
        'reason' => 'Entered twice',
        'confirm_reconciled_override' => true,
    ])
        ->assertOk()
        ->assertJsonPath('data.status', 'voided');

    expect($bank->refresh()->current_balance)->toBe('1000.0000');

    // Double-void rejected with 409 TRANSACTION_ALREADY_VOIDED
    $this->postJson("/api/v1/transactions/{$txnId}/void", [
        'reason' => 'Again',
        'confirm_reconciled_override' => true,
    ])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'TRANSACTION_ALREADY_VOIDED');

    // Revision trail has 4 immutable records: created, updated (meta), updated (monetary), voided
    $this->getJson("/api/v1/transactions/{$txnId}/revisions")
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('data.0.action', 'created')
        ->assertJsonPath('data.3.action', 'voided');

    LedgerInvariantAssertions::assertLedgerBalanced($user);
    LedgerInvariantAssertions::assertTrialBalanceZeroDrift($user);
});
