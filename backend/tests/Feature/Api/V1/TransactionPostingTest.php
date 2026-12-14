<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\LedgerInvariantAssertions;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('posts income, expense, credit-card expense, refund, transfer with fee, adjustment, and FX income with zero drift', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'LKR']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    ExchangeRate::query()->create([
        'user_id' => $user->id,
        'from_currency_code' => 'USD',
        'to_currency_code' => 'LKR',
        'rate' => '300.0000000000',
        'rate_date' => '2026-12-01',
        'source' => 'manual',
    ]);

    $accService = app(AccountManagementService::class);
    $catService = app(CategoryManagementService::class);

    $bank = $accService->create($user, [
        'name' => 'LKR Bank', 'account_type' => AccountType::BANK->value, 'currency_code' => 'LKR', 'opening_balance' => '100000.0000', 'opening_balance_date' => '2026-12-01',
    ]);
    $savings = $accService->create($user, [
        'name' => 'LKR Savings', 'account_type' => AccountType::SAVINGS->value, 'currency_code' => 'LKR', 'opening_balance' => '0.0000', 'opening_balance_date' => '2026-12-01',
    ]);
    $cc = $accService->create($user, [
        'name' => 'Visa Card', 'account_type' => AccountType::CREDIT_CARD->value, 'currency_code' => 'LKR', 'opening_balance' => '0.0000', 'opening_balance_date' => '2026-12-01',
    ]);
    $usdAcc = $accService->create($user, [
        'name' => 'USD Freelance', 'account_type' => AccountType::FOREIGN_CURRENCY->value, 'currency_code' => 'USD', 'opening_balance' => '0.0000', 'opening_balance_date' => '2026-12-01',
    ]);

    $salaryCat = $catService->create($user, ['name' => 'Salary', 'domain_type' => CategoryDomainType::INCOME->value]);
    $foodCat = $catService->create($user, ['name' => 'Food', 'domain_type' => CategoryDomainType::EXPENSE->value]);

    $this->actingAs($user);

    // 1. Cross-currency Income (100 USD -> 30,000 LKR base) + Idempotent replay
    $incRes1 = $this->withHeader('Idempotency-Key', 'txn-inc-1')
        ->postJson('/api/v1/transactions', [
            'transaction_type' => 'income',
            'financial_account_id' => $usdAcc->id,
            'category_id' => $salaryCat->id,
            'transaction_date' => '2026-12-02',
            'amount' => '100.0000',
            'description' => 'Client milestone',
        ])
        ->assertCreated()
        ->assertJsonPath('data.base_amount', '30000.0000');

    $this->withHeader('Idempotency-Key', 'txn-inc-1')
        ->postJson('/api/v1/transactions', [
            'transaction_type' => 'income',
            'financial_account_id' => $usdAcc->id,
            'category_id' => $salaryCat->id,
            'transaction_date' => '2026-12-02',
            'amount' => '100.0000',
            'description' => 'Client milestone',
        ])
        ->assertCreated()
        ->assertHeader('X-Idempotent-Replay', 'true');
    $this->flushHeaders();

    // 2. Credit Card Expense (5,000 LKR)
    $ccExpId = (int) $this->postJson('/api/v1/transactions', [
        'transaction_type' => 'expense',
        'financial_account_id' => $cc->id,
        'category_id' => $foodCat->id,
        'transaction_date' => '2026-12-03',
        'amount' => '5000.0000',
        'description' => 'Supermarket',
    ])->assertCreated()->json('data.id');

    expect($cc->refresh()->current_balance)->toBe('5000.0000');

    // 3. Refund linked to original expense (1,000 LKR contra-expense)
    $this->postJson('/api/v1/transactions', [
        'transaction_type' => 'refund',
        'financial_account_id' => $cc->id,
        'category_id' => $foodCat->id,
        'parent_transaction_id' => $ccExpId,
        'transaction_date' => '2026-12-04',
        'amount' => '1000.0000',
        'description' => 'Damaged item refund',
    ])->assertCreated();

    expect($cc->refresh()->current_balance)->toBe('4000.0000');

    // 4. Transfer with fee
    $this->postJson('/api/v1/transactions', [
        'transaction_type' => 'transfer',
        'financial_account_id' => $bank->id,
        'counter_account_id' => $savings->id,
        'transaction_date' => '2026-12-05',
        'amount' => '20000.0000',
        'fee_amount' => '100.0000',
        'description' => 'Savings sweep',
    ])->assertCreated();

    expect($bank->refresh()->current_balance)->toBe('79900.0000');
    expect($savings->refresh()->current_balance)->toBe('20000.0000');

    // 5. Balance adjustment
    $this->postJson('/api/v1/transactions', [
        'transaction_type' => 'adjustment',
        'financial_account_id' => $bank->id,
        'adjustment_direction' => 'increase',
        'transaction_date' => '2026-12-06',
        'amount' => '100.0000',
        'description' => 'Bank fee reversal adjustment',
    ])->assertCreated();

    expect($bank->refresh()->current_balance)->toBe('80000.0000');

    // Category domain mismatch rejected (income category on expense)
    $this->postJson('/api/v1/transactions', [
        'transaction_type' => 'expense',
        'financial_account_id' => $bank->id,
        'category_id' => $salaryCat->id,
        'transaction_date' => '2026-12-06',
        'amount' => '500.0000',
        'description' => 'Wrong domain',
    ])->assertUnprocessable();

    // GET /api/v1/transactions/{id}
    $this->getJson('/api/v1/transactions/'.$incRes1->json('data.id'))
        ->assertOk()
        ->assertJsonPath('data.description', 'Client milestone');

    LedgerInvariantAssertions::assertLedgerBalanced($user);
    LedgerInvariantAssertions::assertTrialBalanceZeroDrift($user);
});
