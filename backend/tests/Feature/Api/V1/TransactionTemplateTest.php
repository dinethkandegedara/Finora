<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\LedgerInvariantAssertions;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('supports transaction template CRUD and one-click apply with amount override and usage tracking', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Bank', 'account_type' => AccountType::BANK->value, 'currency_code' => 'USD', 'opening_balance' => '1000.0000', 'opening_balance_date' => '2026-12-01',
    ]);
    $fuel = app(CategoryManagementService::class)->create($user, ['name' => 'Fuel', 'domain_type' => CategoryDomainType::EXPENSE->value]);

    $this->actingAs($user);

    $tplId = (int) $this->postJson('/api/v1/transaction-templates', [
        'name' => 'Fuel Fill-Up',
        'transaction_type' => 'expense',
        'financial_account_id' => $bank->id,
        'category_id' => $fuel->id,
        'default_amount' => '45.0000',
        'payee' => 'Shell Station',
        'description' => 'Petrol refill',
    ])->assertCreated()->json('data.id');

    $this->postJson("/api/v1/transaction-templates/{$tplId}/apply", [
        'transaction_date' => '2026-12-10',
        'amount' => '52.5000',
    ])
        ->assertCreated()
        ->assertJsonPath('data.amount', '52.5000')
        ->assertJsonPath('data.payee', 'Shell Station');

    $this->getJson('/api/v1/transaction-templates')
        ->assertOk()
        ->assertJsonPath('data.0.usage_count', 1);

    expect($bank->refresh()->current_balance)->toBe('947.5000');

    $this->deleteJson("/api/v1/transaction-templates/{$tplId}")->assertOk();

    LedgerInvariantAssertions::assertLedgerBalanced($user);
    LedgerInvariantAssertions::assertTrialBalanceZeroDrift($user);
});
