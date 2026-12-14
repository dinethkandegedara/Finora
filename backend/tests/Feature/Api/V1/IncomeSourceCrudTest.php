<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Income\Enums\IncomeType;
use App\Domains\Income\Models\IncomeRecord;
use App\Domains\Income\Models\IncomeSource;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Transactions\Models\Transaction;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('supports CRUD across all 9 income types, enforces income category domain, net <= gross, and tenant isolation', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    $other = User::factory()->create();
    $this->actingAs($user);

    $account = app(AccountManagementService::class)->create($user, [
        'name' => 'Main Bank',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
    ]);

    $catService = app(CategoryManagementService::class);
    $incomeCat = $catService->create($user, [
        'name' => 'Salary',
        'domain_type' => CategoryDomainType::INCOME->value,
    ]);
    $expenseCat = $catService->create($user, [
        'name' => 'Income Tax',
        'domain_type' => CategoryDomainType::EXPENSE->value,
    ]);

    foreach (IncomeType::cases() as $type) {
        $resp = $this->postJson('/api/v1/income-sources', [
            'name' => 'Source '.$type->value,
            'income_type' => $type->value,
            'stability_type' => $type === IncomeType::SALARY ? 'fixed' : 'variable',
            'pay_cadence' => 'monthly',
            'payer_name' => 'Acme Corp',
            'default_currency_code' => 'USD',
            'default_financial_account_id' => $account->id,
            'default_category_id' => $incomeCat->id,
            'expected_gross_amount' => '5000.00',
            'expected_net_amount' => '4200.00',
            'expected_pay_day' => 25,
            'default_deductions_json' => [
                [
                    'deduction_type' => 'tax',
                    'label' => 'Income Tax',
                    'mode' => 'fixed',
                    'amount' => '800.00',
                    'expense_category_id' => $expenseCat->id,
                ],
            ],
        ]);

        $resp->assertCreated()
            ->assertJsonPath('data.income_type', $type->value)
            ->assertJsonPath('data.expected_gross_amount', '5000.0000')
            ->assertJsonPath('data.expected_net_amount', '4200.0000');
    }

    // Rejects expense category as default_category_id
    $this->postJson('/api/v1/income-sources', [
        'name' => 'Bad Cat',
        'income_type' => 'salary',
        'default_currency_code' => 'USD',
        'default_category_id' => $expenseCat->id,
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['details' => ['default_category_id']]]);

    // Rejects expected_net > expected_gross
    $this->postJson('/api/v1/income-sources', [
        'name' => 'Bad Math',
        'income_type' => 'salary',
        'default_currency_code' => 'USD',
        'expected_gross_amount' => '1000.00',
        'expected_net_amount' => '1200.00',
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['details' => ['expected_net_amount']]]);

    $source = IncomeSource::query()->where('user_id', $user->id)->firstOrFail();

    // Update & List
    $this->patchJson("/api/v1/income-sources/{$source->id}", [
        'name' => 'Updated Salary',
        'expected_net_amount' => '4300.00',
    ])->assertOk()->assertJsonPath('data.name', 'Updated Salary');

    $this->getJson('/api/v1/income-sources')->assertOk()->assertJsonCount(9, 'data');

    // Cross-tenant denial
    $this->actingAs($other);
    $this->getJson("/api/v1/income-sources/{$source->id}")->assertNotFound();
    $this->patchJson("/api/v1/income-sources/{$source->id}", ['name' => 'Hack'])->assertNotFound();
    $this->deleteJson("/api/v1/income-sources/{$source->id}")->assertNotFound();

    // Delete unused source succeeds
    $this->actingAs($user);
    $this->deleteJson("/api/v1/income-sources/{$source->id}")
        ->assertOk()
        ->assertJsonPath('data.action', 'deleted');
});

it('enforces MySQL CHECK constraints and tenant scoping on income_records and income_deductions', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    $other = User::factory()->create();

    $source = IncomeSource::query()->create([
        'user_id' => $user->id,
        'name' => 'Consulting',
        'income_type' => 'freelance',
        'default_currency_code' => 'USD',
    ]);

    $account = app(AccountManagementService::class)->create($user, [
        'name' => 'Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
    ]);
    $incomeCat = app(CategoryManagementService::class)->create($user, [
        'name' => 'Freelance Income',
        'domain_type' => CategoryDomainType::INCOME->value,
    ]);

    $txn = Transaction::factory()
        ->for($user)
        ->create([
            'financial_account_id' => $account->id,
            'category_id' => $incomeCat->id,
        ]);

    expect(fn () => DB::table('income_records')->insert([
        'user_id' => $user->id,
        'income_source_id' => $source->id,
        'transaction_id' => $txn->id,
        'received_date' => '2026-12-14',
        'currency_code' => 'USD',
        'gross_amount' => '0.0000',
        'total_deductions_amount' => '0.0000',
        'net_amount' => '0.0000',
        'base_gross_amount' => '0.0000',
        'base_net_amount' => '0.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    $record = IncomeRecord::query()->create([
        'user_id' => $user->id,
        'income_source_id' => $source->id,
        'transaction_id' => $txn->id,
        'received_date' => '2026-12-14',
        'currency_code' => 'USD',
        'gross_amount' => '1000.0000',
        'total_deductions_amount' => '100.0000',
        'net_amount' => '900.0000',
        'base_gross_amount' => '1000.0000',
        'base_net_amount' => '900.0000',
    ]);

    expect(fn () => DB::table('income_deductions')->insert([
        'user_id' => $user->id,
        'income_record_id' => $record->id,
        'deduction_type' => 'tax',
        'label' => 'Zero Tax',
        'amount' => '0.0000',
        'base_amount' => '0.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    $this->actingAs($other);
    expect(IncomeRecord::query()->count())->toBe(0);
    $this->actingAs($user);
    expect(IncomeRecord::query()->count())->toBe(1);
});
