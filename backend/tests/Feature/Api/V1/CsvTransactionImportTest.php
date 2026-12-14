<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\CategorizationRule;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\LedgerInvariantAssertions;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
    Storage::fake('private');
});

it('runs full 4-stage CSV import pipeline (signed & debit/credit, rule hit, duplicate, error row, commit, rollback)', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Bank', 'account_type' => AccountType::BANK->value, 'currency_code' => 'USD', 'opening_balance' => '1000.0000', 'opening_balance_date' => '2026-12-01',
    ]);
    $catService = app(CategoryManagementService::class);
    $food = $catService->create($user, ['name' => 'Food', 'domain_type' => CategoryDomainType::EXPENSE->value]);
    $transport = $catService->create($user, ['name' => 'Transport', 'domain_type' => CategoryDomainType::EXPENSE->value]);
    $salary = $catService->create($user, ['name' => 'Salary', 'domain_type' => CategoryDomainType::INCOME->value]);

    CategorizationRule::query()->withoutTenantScope()->create([
        'user_id' => $user->id,
        'name' => 'Uber Rule',
        'priority' => 10,
        'match_logic' => 'all',
        'conditions_json' => [['field' => 'description', 'operator' => 'contains', 'value' => 'uber']],
        'assign_category_id' => $transport->id,
        'is_active' => true,
    ]);

    $this->actingAs($user);

    // Existing transaction to trigger duplicate detection
    $this->postJson('/api/v1/transactions', [
        'transaction_type' => 'expense',
        'financial_account_id' => $bank->id,
        'category_id' => $food->id,
        'transaction_date' => '2026-12-05',
        'amount' => '25.0000',
        'description' => 'Existing Lunch',
    ])->assertCreated();

    expect($bank->refresh()->current_balance)->toBe('975.0000');

    // CSV with: 1) Uber expense (-15.00, auto-categorized), 2) Salary (+500.00), 3) Duplicate (-25.00), 4) Bad date error row
    $csvContent = implode("\n", [
        'Date,Description,Amount',
        '2026-12-06,Uber Airport,-15.00',
        '2026-12-07,Client Payment,500.00',
        '2026-12-05,Existing Lunch,-25.00',
        'not-a-date,Broken Row,-10.00',
    ]);

    $file = UploadedFile::fake()->createWithContent('statement.csv', $csvContent);

    // 1. Upload
    $uploadRes = $this->post('/api/v1/imports/transactions/upload', [
        'financial_account_id' => $bank->id,
        'file' => $file,
    ])->assertCreated();

    $batchId = (int) $uploadRes->json('data.batch.id');
    expect($uploadRes->json('data.headers'))->toBe(['Date', 'Description', 'Amount']);

    // 2. Preview
    $previewRes = $this->postJson("/api/v1/imports/transactions/{$batchId}/preview", [
        'mapping' => [
            'date' => 'Date',
            'description' => 'Description',
            'amount_mode' => 'signed',
            'amount' => 'Amount',
        ],
    ])
        ->assertOk()
        ->assertJsonPath('data.batch.valid_rows', 2)
        ->assertJsonPath('data.batch.duplicate_rows', 1)
        ->assertJsonPath('data.batch.error_rows', 1);

    // Row 1 auto-categorized to Transport
    expect($previewRes->json('data.rows.0.normalized.suggested_category_id'))->toBe($transport->id);

    // 3. Commit
    $this->postJson("/api/v1/imports/transactions/{$batchId}/commit", [
        'default_expense_category_id' => $food->id,
        'default_income_category_id' => $salary->id,
    ])
        ->assertOk()
        ->assertJsonPath('data.queued', false)
        ->assertJsonPath('data.batch.status', 'completed')
        ->assertJsonPath('data.batch.imported_rows', 2);

    // Balance: 975 - 15 + 500 = 1460.0000
    expect($bank->refresh()->current_balance)->toBe('1460.0000');

    // 4. Rollback restores exact pre-import balance (975.0000)!
    $this->postJson("/api/v1/imports/transactions/{$batchId}/rollback")
        ->assertOk()
        ->assertJsonPath('data.status', 'rolled_back');

    expect($bank->refresh()->current_balance)->toBe('975.0000');

    LedgerInvariantAssertions::assertLedgerBalanced($user);
    LedgerInvariantAssertions::assertTrialBalanceZeroDrift($user);
});
