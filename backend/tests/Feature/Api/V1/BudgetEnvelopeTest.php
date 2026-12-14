<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Models\JournalEntry;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('funds, reallocates, and releases virtual envelopes with zero mutation of physical bank balances or journal_entries, blocks insufficient balance, and enforces tenant isolation', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);
    $other = User::factory()->create();

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '1000.0000',
        'opening_balance_date' => '2026-12-01',
    ]);

    $journalCountBefore = JournalEntry::query()->withoutTenantScope()->where('user_id', $user->id)->count();

    $this->actingAs($user);

    $budgetId = (int) $this->postJson('/api/v1/budgets', [
        'name' => 'Envelope Plan',
        'methodology' => 'envelope',
        'currency_code' => 'USD',
    ])->assertCreated()->json('data.id');

    $envA = (int) $this->postJson("/api/v1/budgets/{$budgetId}/envelopes", [
        'name' => 'Dining Envelope',
        'target_balance' => '200.00',
    ])->assertCreated()->json('data.id');

    $envB = (int) $this->postJson("/api/v1/budgets/{$budgetId}/envelopes", [
        'name' => 'Fuel Envelope',
        'target_balance' => '150.00',
    ])->assertCreated()->json('data.id');

    // Fund Dining $200
    $this->postJson("/api/v1/budget-envelopes/{$envA}/fund", ['amount' => '200.00'])
        ->assertOk()
        ->assertJsonPath('data.current_balance', '200.0000');

    // Reallocate $60 Dining -> Fuel (zero-sum: 140 + 60 = 200)
    $this->postJson('/api/v1/budget-envelopes/reallocate', [
        'from_envelope_id' => $envA,
        'to_envelope_id' => $envB,
        'amount' => '60.00',
    ])->assertOk()
        ->assertJsonPath('data.from_envelope.current_balance', '140.0000')
        ->assertJsonPath('data.to_envelope.current_balance', '60.0000');

    // Insufficient balance -> 422
    $this->postJson('/api/v1/budget-envelopes/reallocate', [
        'from_envelope_id' => $envB,
        'to_envelope_id' => $envA,
        'amount' => '100.00',
    ])->assertStatus(422);

    // Release $40 from Dining back to Unallocated Pool
    $this->postJson("/api/v1/budget-envelopes/{$envA}/release", ['amount' => '40.00'])
        ->assertOk()
        ->assertJsonPath('data.current_balance', '100.0000');

    // CRITICAL INVARIANT: ZERO mutation of journal_entries or physical bank balance!
    $bank->refresh();
    expect($bank->current_balance)->toBe('1000.0000');
    expect(JournalEntry::query()->withoutTenantScope()->where('user_id', $user->id)->count())->toBe($journalCountBefore);

    // Cross-tenant denial
    $this->actingAs($other);
    $this->postJson("/api/v1/budget-envelopes/{$envA}/fund", ['amount' => '10.00'])->assertNotFound();
});
