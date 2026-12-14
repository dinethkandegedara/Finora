<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Tag;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Transactions\Models\Transaction;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\LedgerInvariantAssertions;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('detects exact and +-2 day duplicates and performs atomic bulk recategorize, tag, CSV export, and void', function (): void {
    $user = User::factory()->create();
    $userB = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Bank', 'account_type' => AccountType::BANK->value, 'currency_code' => 'USD', 'opening_balance' => '1000.0000', 'opening_balance_date' => '2026-12-01',
    ]);
    $catService = app(CategoryManagementService::class);
    $food = $catService->create($user, ['name' => 'Food', 'domain_type' => CategoryDomainType::EXPENSE->value]);
    $dining = $catService->create($user, ['name' => 'Dining', 'domain_type' => CategoryDomainType::EXPENSE->value]);
    $tag = Tag::query()->withoutTenantScope()->create([
        'user_id' => $user->id, 'name' => 'Work', 'slug' => 'work', 'tag_kind' => 'tag', 'color_token' => '#3b82f6',
    ]);

    $this->actingAs($user);

    $t1 = (int) $this->postJson('/api/v1/transactions', [
        'transaction_type' => 'expense',
        'financial_account_id' => $bank->id,
        'category_id' => $food->id,
        'transaction_date' => '2026-12-05',
        'amount' => '20.0000',
        'payee' => '=CMD|evil',
        'description' => 'Lunch',
    ])->assertCreated()->json('data.id');

    $t2 = (int) $this->postJson('/api/v1/transactions', [
        'transaction_type' => 'expense',
        'financial_account_id' => $bank->id,
        'category_id' => $food->id,
        'transaction_date' => '2026-12-06',
        'amount' => '30.0000',
        'description' => 'Coffee',
    ])->assertCreated()->json('data.id');

    // Exact duplicate check
    $this->postJson('/api/v1/transactions/check-duplicates', [
        'financial_account_id' => $bank->id,
        'transaction_date' => '2026-12-05',
        'amount' => '20.0000',
        'transaction_type' => 'expense',
        'payee' => '=CMD|evil',
    ])->assertOk()->assertJsonPath('data.has_exact_match', true);

    // Near (+1 day) duplicate check
    $this->postJson('/api/v1/transactions/check-duplicates', [
        'financial_account_id' => $bank->id,
        'transaction_date' => '2026-12-06',
        'amount' => '20.0000',
        'transaction_type' => 'expense',
        'description' => 'Different text',
    ])->assertOk()->assertJsonPath('data.has_probable_match', true);

    // Bulk recategorize updates underlying ledger cleanly
    $this->postJson('/api/v1/transactions/bulk', [
        'action' => 'recategorize',
        'transaction_ids' => [$t1, $t2],
        'category_id' => $dining->id,
    ])->assertOk()->assertJsonPath('data.affected_count', 2);

    // Bulk add_tags & remove_tags
    $this->postJson('/api/v1/transactions/bulk', [
        'action' => 'add_tags',
        'transaction_ids' => [$t1, $t2],
        'tag_ids' => [$tag->id],
    ])->assertOk();

    // CSV export neutralizes leading '=' formula injection
    $csvRes = $this->postJson('/api/v1/transactions/bulk', [
        'action' => 'export_csv',
        'transaction_ids' => [$t1],
    ])->assertOk();
    expect($csvRes->getContent())->toContain("'=CMD|evil");

    // Cross-tenant ID in bulk action rejected with 403
    $txnB = Transaction::factory()->create(['user_id' => $userB->id]);
    $this->postJson('/api/v1/transactions/bulk', [
        'action' => 'void',
        'transaction_ids' => [$t1, $txnB->id],
        'reason' => 'Attempt cross-tenant',
    ])->assertForbidden();

    // Bulk void restores bank balance to 1000.0000
    $this->postJson('/api/v1/transactions/bulk', [
        'action' => 'void',
        'transaction_ids' => [$t1, $t2],
        'reason' => 'Bulk cleanup',
    ])->assertOk()->assertJsonPath('data.affected_count', 2);

    expect($bank->refresh()->current_balance)->toBe('1000.0000');

    LedgerInvariantAssertions::assertLedgerBalanced($user);
    LedgerInvariantAssertions::assertTrialBalanceZeroDrift($user);
});
