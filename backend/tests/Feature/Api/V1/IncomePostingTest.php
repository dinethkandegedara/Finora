<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Income\Models\IncomeSource;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\LedgerInvariantAssertions;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('posts gross-to-net salary with tax expense and asset-tracked pension, FX allocation with zero drift, and void reversal', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'LKR']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    $other = User::factory()->create();

    ExchangeRate::query()->create([
        'user_id' => $user->id,
        'from_currency_code' => 'USD',
        'to_currency_code' => 'LKR',
        'rate' => '299.3333333333',
        'rate_date' => '2026-12-01',
        'source' => 'manual',
    ]);

    $accService = app(AccountManagementService::class);
    $catService = app(CategoryManagementService::class);

    $bank = $accService->create($user, [
        'name' => 'HNB Savings',
        'account_type' => AccountType::SAVINGS->value,
        'currency_code' => 'LKR',
    ]);
    $pensionAcc = $accService->create($user, [
        'name' => 'EPF / Pension Fund',
        'account_type' => AccountType::INVESTMENT->value,
        'currency_code' => 'LKR',
    ]);
    $usdBank = $accService->create($user, [
        'name' => 'USD Retainer Account',
        'account_type' => AccountType::FOREIGN_CURRENCY->value,
        'currency_code' => 'USD',
    ]);

    $salaryCat = $catService->create($user, ['name' => 'Salary', 'domain_type' => CategoryDomainType::INCOME->value]);
    $taxCat = $catService->create($user, ['name' => 'Income Tax', 'domain_type' => CategoryDomainType::EXPENSE->value]);

    $salarySource = IncomeSource::query()->create([
        'user_id' => $user->id,
        'name' => 'Primary Tech Salary',
        'income_type' => 'salary',
        'stability_type' => 'fixed',
        'pay_cadence' => 'monthly',
        'payer_name' => 'FinTech Ltd',
        'default_currency_code' => 'LKR',
        'default_financial_account_id' => $bank->id,
        'default_category_id' => $salaryCat->id,
    ]);

    $this->actingAs($user);

    // 1. Gross 100,000 LKR -> Tax 12,000 (expense) + Pension 8,000 (asset account) -> Net 80,000 (bank)
    $res = $this->withHeader('Idempotency-Key', 'inc-sal-1')
        ->postJson('/api/v1/income-records', [
            'income_source_id' => $salarySource->id,
            'financial_account_id' => $bank->id,
            'category_id' => $salaryCat->id,
            'received_date' => '2026-12-25',
            'pay_period_start' => '2026-12-01',
            'pay_period_end' => '2026-12-31',
            'gross_amount' => '100000.00',
            'deductions' => [
                [
                    'deduction_type' => 'tax',
                    'label' => 'APIT Income Tax',
                    'amount' => '12000.00',
                    'expense_category_id' => $taxCat->id,
                ],
                [
                    'deduction_type' => 'pension_retirement',
                    'label' => 'Employee EPF 8%',
                    'amount' => '8000.00',
                    'destination_account_id' => $pensionAcc->id,
                ],
            ],
        ]);

    $res->assertCreated()
        ->assertJsonPath('data.gross_amount', '100000.0000')
        ->assertJsonPath('data.total_deductions_amount', '20000.0000')
        ->assertJsonPath('data.net_amount', '80000.0000')
        ->assertJsonCount(2, 'data.deductions');

    $bank->refresh();
    $pensionAcc->refresh();
    expect($bank->current_balance)->toBe('80000.0000');
    expect($pensionAcc->current_balance)->toBe('8000.0000');

    // 2. Foreign-currency gross-to-net with awkward FX rate (299.3333333333) -> 0.0000 ledger drift
    $fxRes = $this->withHeader('Idempotency-Key', 'inc-fx-1')
        ->postJson('/api/v1/income-records', [
            'income_source_id' => $salarySource->id,
            'financial_account_id' => $usdBank->id,
            'category_id' => $salaryCat->id,
            'received_date' => '2026-12-26',
            'gross_amount' => '100.00',
            'deductions' => [
                ['deduction_type' => 'platform_commission', 'label' => 'Platform 10%', 'amount' => '10.00', 'expense_category_id' => $taxCat->id],
                ['deduction_type' => 'tax', 'label' => 'Withholding 1/3', 'amount' => '33.33', 'expense_category_id' => $taxCat->id],
            ],
        ]);

    $fxRes->assertCreated()->assertJsonPath('data.net_amount', '56.6700');

    LedgerInvariantAssertions::assertLedgerBalanced($user);

    // 3. Rejects deductions > gross
    $this->withHeader('Idempotency-Key', 'inc-bad-1')
        ->postJson('/api/v1/income-records', [
            'income_source_id' => $salarySource->id,
            'financial_account_id' => $bank->id,
            'received_date' => '2026-12-27',
            'gross_amount' => '100.00',
            'deductions' => [
                ['deduction_type' => 'tax', 'label' => 'Too Much', 'amount' => '150.00'],
            ],
        ])->assertStatus(422);

    // 4. Voiding salary record reverses bank & pension balances to 0.0000
    $recordId = (int) $res->json('data.id');
    $this->postJson("/api/v1/income-records/{$recordId}/void", ['reason' => 'Duplicate payslip'])
        ->assertOk()
        ->assertJsonPath('data.transaction_status', 'voided');

    $bank->refresh();
    $pensionAcc->refresh();
    expect($bank->current_balance)->toBe('0.0000');
    expect($pensionAcc->current_balance)->toBe('0.0000');

    LedgerInvariantAssertions::assertLedgerBalanced($user);

    // 5. Cross-tenant denial
    $this->actingAs($other);
    $this->getJson("/api/v1/income-records/{$recordId}")->assertNotFound();
    $this->postJson("/api/v1/income-records/{$recordId}/void")->assertNotFound();
});
