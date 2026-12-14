<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Brick\Math\BigDecimal;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\LedgerInvariantAssertions;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('posts multi-line foreign-currency split expenses with exact Largest-Remainder base allocation and zero drift', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'LKR']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    ExchangeRate::query()->create([
        'user_id' => $user->id,
        'from_currency_code' => 'USD',
        'to_currency_code' => 'LKR',
        'rate' => '301.3333000000',
        'rate_date' => '2026-12-01',
        'source' => 'manual',
    ]);

    $accService = app(AccountManagementService::class);
    $catService = app(CategoryManagementService::class);

    $usdAcc = $accService->create($user, [
        'name' => 'USD Card', 'account_type' => AccountType::FOREIGN_CURRENCY->value, 'currency_code' => 'USD', 'opening_balance' => '500.0000', 'opening_balance_date' => '2026-12-01',
    ]);

    $cat1 = $catService->create($user, ['name' => 'Groceries', 'domain_type' => CategoryDomainType::EXPENSE->value]);
    $cat2 = $catService->create($user, ['name' => 'Household', 'domain_type' => CategoryDomainType::EXPENSE->value]);
    $cat3 = $catService->create($user, ['name' => 'Personal Care', 'domain_type' => CategoryDomainType::EXPENSE->value]);

    $this->actingAs($user);

    // Mismatched split sum -> 422 SPLIT_SUM_MISMATCH
    $this->postJson('/api/v1/transactions', [
        'transaction_type' => 'expense',
        'financial_account_id' => $usdAcc->id,
        'transaction_date' => '2026-12-05',
        'amount' => '100.0000',
        'description' => 'Bad Split',
        'is_split' => true,
        'splits' => [
            ['category_id' => $cat1->id, 'amount' => '50.0000'],
            ['category_id' => $cat2->id, 'amount' => '40.0000'],
        ],
    ])->assertUnprocessable()->assertJsonPath('error.code', 'SPLIT_SUM_MISMATCH');

    // Valid 3-way split of 100.00 USD at rate 301.3333 -> base = 30,133.33 LKR
    $res = $this->postJson('/api/v1/transactions', [
        'transaction_type' => 'expense',
        'financial_account_id' => $usdAcc->id,
        'transaction_date' => '2026-12-05',
        'amount' => '100.0000',
        'description' => 'Supermarket Trip',
        'is_split' => true,
        'splits' => [
            ['category_id' => $cat1->id, 'amount' => '33.3300', 'memo' => 'Food'],
            ['category_id' => $cat2->id, 'amount' => '33.3300', 'memo' => 'Soap'],
            ['category_id' => $cat3->id, 'amount' => '33.3400', 'memo' => 'Shampoo'],
        ],
    ])
        ->assertCreated()
        ->assertJsonPath('data.is_split', true)
        ->assertJsonPath('data.category_id', null)
        ->assertJsonCount(3, 'data.splits');

    $baseTotal = BigDecimal::of((string) $res->json('data.base_amount'));
    $splitBaseSum = BigDecimal::zero();
    foreach ($res->json('data.splits') as $s) {
        $splitBaseSum = $splitBaseSum->plus(BigDecimal::of((string) $s['base_amount']));
    }
    expect($splitBaseSum->compareTo($baseTotal))->toBe(0);

    // Category summary automatically reflects split lines
    $this->getJson('/api/v1/categories/summary?domain_type=expense&date_from=2026-12-01&date_to=2026-12-31')
        ->assertOk()
        ->assertJsonPath('data.domain_total_base', (string) $baseTotal->toScale(4));

    LedgerInvariantAssertions::assertLedgerBalanced($user);
    LedgerInvariantAssertions::assertTrialBalanceZeroDrift($user);
});
