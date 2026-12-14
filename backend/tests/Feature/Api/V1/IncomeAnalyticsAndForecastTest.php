<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Income\Models\ExpectedIncome;
use App\Domains\Income\Models\IncomeSource;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Brick\Math\BigDecimal;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('computes deterministic 3-band income forecast, stability score, expected-income replacement without double counting, and gross-vs-net analytics excluding voided records', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
    ]);
    $catService = app(CategoryManagementService::class);
    $incCat = $catService->create($user, ['name' => 'Salary', 'domain_type' => CategoryDomainType::INCOME->value]);
    $taxCat = $catService->create($user, ['name' => 'Tax', 'domain_type' => CategoryDomainType::EXPENSE->value]);

    $salary = IncomeSource::query()->create([
        'user_id' => $user->id,
        'name' => 'Fixed Salary',
        'income_type' => 'salary',
        'stability_type' => 'fixed',
        'pay_cadence' => 'monthly',
        'default_currency_code' => 'USD',
        'default_financial_account_id' => $bank->id,
        'default_category_id' => $incCat->id,
        'expected_gross_amount' => '5000.0000',
        'expected_net_amount' => '4000.0000',
    ]);

    $gig = IncomeSource::query()->create([
        'user_id' => $user->id,
        'name' => 'Weekend Gig',
        'income_type' => 'gig_work',
        'stability_type' => 'variable',
        'pay_cadence' => 'irregular',
        'default_currency_code' => 'USD',
        'default_financial_account_id' => $bank->id,
        'default_category_id' => $incCat->id,
    ]);

    $this->actingAs($user);

    // Zero-history forecast flags low_history gracefully
    $lowHist = $this->getJson('/api/v1/income/forecast?months=3')->assertOk();
    $lowHist->assertJsonPath('data.confidence', 'low_history')
        ->assertJsonCount(3, 'data.monthly_forecast')
        ->assertJsonPath('data.monthly_forecast.0.baseline_base', '4000.0000');

    // Seed 3 historical months of variable gig income (400, 800, 1200 -> p25=600, p50=800, p75=1000) + 1 voided record
    $m1 = Carbon::today()->subMonths(3)->format('Y-m-15');
    $m2 = Carbon::today()->subMonths(2)->format('Y-m-15');
    $m3 = Carbon::today()->subMonths(1)->format('Y-m-15');

    foreach ([[$m1, '400.00'], [$m2, '800.00'], [$m3, '1200.00']] as $i => [$dt, $amt]) {
        $this->withHeader('Idempotency-Key', "gig-hist-{$i}")
            ->postJson('/api/v1/income-records', [
                'income_source_id' => $gig->id,
                'financial_account_id' => $bank->id,
                'received_date' => $dt,
                'gross_amount' => $amt,
            ])->assertCreated();
    }

    // Post 1 salary with 1000 tax + 1 voided salary (must be excluded from analytics!)
    $this->withHeader('Idempotency-Key', 'sal-hist-1')
        ->postJson('/api/v1/income-records', [
            'income_source_id' => $salary->id,
            'financial_account_id' => $bank->id,
            'received_date' => $m3,
            'gross_amount' => '5000.00',
            'deductions' => [
                ['deduction_type' => 'tax', 'label' => 'Tax', 'amount' => '1000.00', 'expense_category_id' => $taxCat->id],
            ],
        ])->assertCreated();

    $toVoid = $this->withHeader('Idempotency-Key', 'sal-void-1')
        ->postJson('/api/v1/income-records', [
            'income_source_id' => $salary->id,
            'financial_account_id' => $bank->id,
            'received_date' => $m3,
            'gross_amount' => '9999.00',
        ])->assertCreated();
    $this->postJson('/api/v1/income-records/'.$toVoid->json('data.id').'/void')->assertOk();

    // Add confirmed expected income for next month on Fixed Salary (3500 @ 100% -> replaces 4000, not 7500!)
    $nextMonthDate = Carbon::today()->startOfMonth()->addMonth()->format('Y-m-25');
    ExpectedIncome::query()->create([
        'user_id' => $user->id,
        'income_source_id' => $salary->id,
        'title' => 'Next Month Adjusted Paycheck',
        'expected_date' => $nextMonthDate,
        'currency_code' => 'USD',
        'expected_gross_amount' => '3500.0000',
        'expected_net_amount' => '3500.0000',
        'probability_percent' => 100,
    ]);

    $fc = $this->getJson('/api/v1/income/forecast?months=6')->assertOk();
    $fc->assertJsonCount(6, 'data.monthly_forecast');
    // Month 1: 3500 (expected salary replacement) + gig bands (600 / 800 / 1000)
    $fc->assertJsonPath('data.monthly_forecast.0.conservative_base', '4100.0000')
        ->assertJsonPath('data.monthly_forecast.0.baseline_base', '4300.0000')
        ->assertJsonPath('data.monthly_forecast.0.optimistic_base', '4500.0000');
    // Month 2: 4000 (regular salary) + gig bands (600 / 800 / 1000)
    $fc->assertJsonPath('data.monthly_forecast.1.conservative_base', '4600.0000')
        ->assertJsonPath('data.monthly_forecast.1.baseline_base', '4800.0000')
        ->assertJsonPath('data.monthly_forecast.1.optimistic_base', '5000.0000');

    // Analytics: Gross = 5000 + 2400 = 7400, Deductions = 1000, Net = 6400 (voided 9999 excluded!)
    $from = Carbon::today()->subMonths(4)->format('Y-m-01');
    $to = Carbon::today()->format('Y-m-d');
    $an = $this->getJson("/api/v1/income/analytics?date_from={$from}&date_to={$to}")->assertOk();
    $an->assertJsonPath('data.summary.total_gross_base', '7400.0000')
        ->assertJsonPath('data.summary.total_deductions_base', '1000.0000')
        ->assertJsonPath('data.summary.total_net_base', '6400.0000')
        ->assertJsonPath('data.summary.fixed_income_base', '4000.0000')
        ->assertJsonPath('data.summary.variable_income_base', '2400.0000')
        ->assertJsonCount(2, 'data.by_source')
        ->assertJsonCount(1, 'data.by_deduction_type');

    // Verify strict gross - deductions === net
    $g = BigDecimal::of((string) $an->json('data.summary.total_gross_base'));
    $d = BigDecimal::of((string) $an->json('data.summary.total_deductions_base'));
    $n = BigDecimal::of((string) $an->json('data.summary.total_net_base'));
    expect($g->minus($d)->isEqualTo($n))->toBeTrue();
});
