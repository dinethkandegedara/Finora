<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('filters by parent category expanding to children & split lines and computes summary excluding transfers', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    $accService = app(AccountManagementService::class);
    $catService = app(CategoryManagementService::class);

    $bank = $accService->create($user, [
        'name' => 'Bank', 'account_type' => AccountType::BANK->value, 'currency_code' => 'USD', 'opening_balance' => '2000.0000', 'opening_balance_date' => '2026-12-01',
    ]);
    $savings = $accService->create($user, [
        'name' => 'Savings', 'account_type' => AccountType::SAVINGS->value, 'currency_code' => 'USD', 'opening_balance' => '0.0000', 'opening_balance_date' => '2026-12-01',
    ]);

    $food = $catService->create($user, ['name' => 'Food', 'domain_type' => CategoryDomainType::EXPENSE->value]);
    $groceries = $catService->create($user, ['name' => 'Groceries', 'domain_type' => CategoryDomainType::EXPENSE->value, 'parent_id' => $food->id]);
    $other = $catService->create($user, ['name' => 'Other', 'domain_type' => CategoryDomainType::EXPENSE->value]);
    $salary = $catService->create($user, ['name' => 'Salary', 'domain_type' => CategoryDomainType::INCOME->value]);

    $this->actingAs($user);

    // 1. Income: 1000
    $this->postJson('/api/v1/transactions', [
        'transaction_type' => 'income', 'financial_account_id' => $bank->id, 'category_id' => $salary->id, 'transaction_date' => '2026-12-02', 'amount' => '1000.0000', 'description' => 'Monthly Pay',
    ])->assertCreated();

    // 2. Child-category expense: 120 (under Groceries)
    $this->postJson('/api/v1/transactions', [
        'transaction_type' => 'expense', 'financial_account_id' => $bank->id, 'category_id' => $groceries->id, 'transaction_date' => '2026-12-03', 'amount' => '120.0000', 'description' => 'Keells Market',
    ])->assertCreated();

    // 3. Split expense touching Groceries (50) + Other (30) = 80
    $this->postJson('/api/v1/transactions', [
        'transaction_type' => 'expense', 'financial_account_id' => $bank->id, 'transaction_date' => '2026-12-04', 'amount' => '80.0000', 'description' => 'Mixed Basket', 'is_split' => true,
        'splits' => [
            ['category_id' => $groceries->id, 'amount' => '50.0000'],
            ['category_id' => $other->id, 'amount' => '30.0000'],
        ],
    ])->assertCreated();

    // 4. Transfer: 500 (excluded from summary inflow/outflow!)
    $this->postJson('/api/v1/transactions', [
        'transaction_type' => 'transfer', 'financial_account_id' => $bank->id, 'counter_account_id' => $savings->id, 'transaction_date' => '2026-12-05', 'amount' => '500.0000', 'description' => 'Savings Sweep',
    ])->assertCreated();

    // Full register summary: inflow=1000, outflow=200, net=800, matched=4
    $this->getJson('/api/v1/transactions')
        ->assertOk()
        ->assertJsonPath('meta.summary.total_inflow_base', '1000.0000')
        ->assertJsonPath('meta.summary.total_outflow_base', '200.0000')
        ->assertJsonPath('meta.summary.net_flow_base', '800.0000')
        ->assertJsonPath('meta.summary.matched_count', 4);

    // Filtering by parent Food category matches BOTH the Groceries expense AND the Split expense!
    $this->getJson("/api/v1/transactions?category_ids[]={$food->id}")
        ->assertOk()
        ->assertJsonCount(2, 'data');

    // Text search matches Keells
    $this->getJson('/api/v1/transactions?search=keells')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.description', 'Keells Market');
});
