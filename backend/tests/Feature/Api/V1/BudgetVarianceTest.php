<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Expenses\Services\SharedExpenseService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Transactions\DTOs\CreateTransactionDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\TransactionPostingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('calculates planned-vs-actual variance without parent/child double counting, deducts refunds, excludes shared receivable shares and transfers, and detects unbudgeted spending', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);
    $other = User::factory()->create();

    $accService = app(AccountManagementService::class);
    $bank = $accService->create($user, [
        'name' => 'Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '3000.0000',
        'opening_balance_date' => Carbon::today()->startOfMonth()->toDateString(),
    ]);
    $savings = $accService->create($user, [
        'name' => 'Savings',
        'account_type' => AccountType::SAVINGS->value,
        'currency_code' => 'USD',
    ]);

    $catService = app(CategoryManagementService::class);
    $food = $catService->create($user, ['name' => 'Food', 'domain_type' => CategoryDomainType::EXPENSE->value]);
    $dining = $catService->create($user, ['name' => 'Dining Out', 'domain_type' => CategoryDomainType::EXPENSE->value, 'parent_id' => $food->id]);
    $coffee = $catService->create($user, ['name' => 'Coffee', 'domain_type' => CategoryDomainType::EXPENSE->value, 'parent_id' => $food->id]);
    $gaming = $catService->create($user, ['name' => 'Gaming', 'domain_type' => CategoryDomainType::EXPENSE->value]);

    $this->actingAs($user);

    $budgetRes = $this->postJson('/api/v1/budgets', [
        'name' => 'Dec Budget',
        'methodology' => 'category',
        'cadence' => 'monthly',
        'currency_code' => 'USD',
    ])->assertCreated();
    $budgetId = (int) $budgetRes->json('data.id');

    $periodsRes = $this->getJson("/api/v1/budgets/{$budgetId}/periods")->assertOk();
    $periodId = (int) $periodsRes->json('data.0.id');

    // Allocate Food (parent) = 500 AND Dining Out (child) = 200 (Coffee is unallocated child of Food -> rolls into Food!)
    $this->putJson("/api/v1/budget-periods/{$periodId}/allocations", [
        'expected_income_amount' => '2000.00',
        'allocations' => [
            ['category_id' => $food->id, 'allocation_group' => 'needs', 'planned_amount' => '500.00'],
            ['category_id' => $dining->id, 'allocation_group' => 'wants', 'planned_amount' => '200.00'],
        ],
    ])->assertOk();

    $today = Carbon::today()->toDateString();
    $posting = app(TransactionPostingService::class);

    // 1. Coffee $50 (rolls up into Food!) + Refund $10 on Coffee -> Food actual = $40
    $posting->create($user, new CreateTransactionDto(
        transactionType: TransactionType::EXPENSE,
        financialAccountId: $bank->id,
        transactionDate: $today,
        amount: '50.0000',
        description: 'Morning Coffee',
        categoryId: $coffee->id,
    ));
    $posting->create($user, new CreateTransactionDto(
        transactionType: TransactionType::REFUND,
        financialAccountId: $bank->id,
        transactionDate: $today,
        amount: '10.0000',
        description: 'Coffee Refund',
        categoryId: $coffee->id,
    ));

    // 2. Shared Dinner on Dining Out: $120 paid, $40 personal + $80 Alex -> Dining actual MUST be $40 (NOT $120 and NOT double-counted in Food!)
    app(SharedExpenseService::class)->create($user, [
        'financial_account_id' => $bank->id,
        'category_id' => $dining->id,
        'transaction_date' => $today,
        'total_amount' => '120.00',
        'description' => 'Shared Dinner',
        'split_mode' => 'exact_amounts',
        'personal_share_amount' => '40.00',
        'participants' => [['participant_name' => 'Alex', 'share_amount' => '80.00']],
    ]);

    // 3. Transfer $500 Checking -> Savings (MUST NOT appear in budget spending!)
    $posting->create($user, new CreateTransactionDto(
        transactionType: TransactionType::TRANSFER,
        financialAccountId: $bank->id,
        counterAccountId: $savings->id,
        transactionDate: $today,
        amount: '500.0000',
        description: 'Save cash',
    ));

    // 4. Unbudgeted Gaming expense $75
    $posting->create($user, new CreateTransactionDto(
        transactionType: TransactionType::EXPENSE,
        financialAccountId: $bank->id,
        transactionDate: $today,
        amount: '75.0000',
        description: 'Video Game',
        categoryId: $gaming->id,
    ));

    $varRes = $this->getJson("/api/v1/budget-periods/{$periodId}/variance")->assertOk();
    $varRes->assertJsonPath('data.summary.total_planned', '700.0000')
        ->assertJsonPath('data.summary.total_actual_spent', '80.0000') // 40 (Food/Coffee) + 40 (Dining personal)
        ->assertJsonPath('data.summary.unbudgeted_spent_total', '75.0000')
        ->assertJsonCount(1, 'data.unbudgeted_spending');

    $allocs = collect($varRes->json('data.allocations'))->keyBy('category_id');
    expect($allocs[$food->id]['actual_spent'])->toBe('40.0000');
    expect($allocs[$dining->id]['actual_spent'])->toBe('40.0000');

    // Cross-tenant denial
    $this->actingAs($other);
    $this->getJson("/api/v1/budget-periods/{$periodId}/variance")->assertNotFound();
});
