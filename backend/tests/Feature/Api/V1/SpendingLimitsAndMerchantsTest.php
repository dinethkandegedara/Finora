<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Expenses\Models\ExpenseDetail;
use App\Domains\Expenses\Models\Merchant;
use App\Domains\Expenses\Models\SpendingLimit;
use App\Domains\Expenses\Models\Subscription;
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

it('evaluates category spending limits with subcategory roll-up and refund reduction, computes expense analytics, and merges merchants atomically', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);
    $other = User::factory()->create();

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '2000.0000',
        'opening_balance_date' => Carbon::today()->startOfMonth()->toDateString(),
    ]);
    $catService = app(CategoryManagementService::class);
    $foodParent = $catService->create($user, ['name' => 'Food', 'domain_type' => CategoryDomainType::EXPENSE->value]);
    $coffeeChild = $catService->create($user, [
        'name' => 'Coffee',
        'domain_type' => CategoryDomainType::EXPENSE->value,
        'parent_id' => $foodParent->id,
    ]);

    $this->actingAs($user);

    // 1. Create monthly spending limit of $100 on Food parent (warning at 80%)
    $limRes = $this->postJson('/api/v1/spending-limits', [
        'name' => 'Monthly Food Cap',
        'scope_type' => 'category',
        'category_id' => $foodParent->id,
        'period_type' => 'monthly',
        'limit_amount' => '100.00',
        'currency_code' => 'USD',
        'warning_threshold_percent' => 80,
    ])->assertCreated();

    $today = Carbon::today()->toDateString();
    $posting = app(TransactionPostingService::class);

    // Post $90 on Coffee child -> parent Food limit hits 90% (warning!)
    $txn1 = $posting->create($user, new CreateTransactionDto(
        transactionType: TransactionType::EXPENSE,
        financialAccountId: $bank->id,
        transactionDate: $today,
        amount: '90.0000',
        description: 'Specialty Coffee',
        categoryId: $coffeeChild->id,
    ));

    $this->getJson('/api/v1/spending-limits')
        ->assertOk()
        ->assertJsonPath('data.0.spent_amount', '90.0000')
        ->assertJsonPath('data.0.status', 'warning');

    // Post $30 refund on Coffee child -> net spend drops to $60 (ok!)
    $posting->create($user, new CreateTransactionDto(
        transactionType: TransactionType::REFUND,
        financialAccountId: $bank->id,
        transactionDate: $today,
        amount: '30.0000',
        description: 'Coffee Refund',
        categoryId: $coffeeChild->id,
    ));

    $this->getJson('/api/v1/spending-limits')
        ->assertOk()
        ->assertJsonPath('data.0.spent_amount', '60.0000')
        ->assertJsonPath('data.0.remaining_amount', '40.0000')
        ->assertJsonPath('data.0.status', 'ok');

    // 2. Expense analytics reflects net $60
    $this->getJson('/api/v1/expenses/analytics')
        ->assertOk()
        ->assertJsonPath('data.summary.total_net_expense_base', '60.0000');

    // 3. Merchant CRUD, Merge across expense_details/subscriptions/spending_limits, and Top Merchants
    $m1 = $this->postJson('/api/v1/merchants', ['name' => 'Uber *Trip 123'])->assertCreated();
    $m2 = $this->postJson('/api/v1/merchants', ['name' => 'Uber'])->assertCreated();
    $m1Id = (int) $m1->json('data.id');
    $m2Id = (int) $m2->json('data.id');

    ExpenseDetail::query()->create([
        'user_id' => $user->id,
        'transaction_id' => $txn1->id,
        'merchant_id' => $m1Id,
        'expense_nature' => 'discretionary',
        'is_essential' => false,
        'personal_share_amount' => '90.0000',
        'reimbursable_share_amount' => '0.0000',
    ]);
    Subscription::query()->create([
        'user_id' => $user->id,
        'name' => 'Uber One',
        'merchant_id' => $m1Id,
        'category_id' => $foodParent->id,
        'billing_cycle' => 'monthly',
        'amount' => '9.9900',
        'currency_code' => 'USD',
        'start_date' => $today,
        'next_billing_date' => $today,
    ]);
    SpendingLimit::query()->create([
        'user_id' => $user->id,
        'name' => 'Uber Cap',
        'scope_type' => 'merchant',
        'merchant_id' => $m1Id,
        'period_type' => 'monthly',
        'limit_amount' => '150.0000',
        'currency_code' => 'USD',
    ]);

    // Self-merge rejected with 422
    $this->postJson("/api/v1/merchants/{$m1Id}/merge", ['target_merchant_id' => $m1Id])->assertStatus(422);

    // Merge m1 -> m2 reassigns all 3 tables & deletes m1
    $this->postJson("/api/v1/merchants/{$m1Id}/merge", ['target_merchant_id' => $m2Id])
        ->assertOk()
        ->assertJsonPath('data.id', $m2Id);

    expect(Merchant::query()->find($m1Id))->toBeNull();
    expect(ExpenseDetail::query()->where('merchant_id', $m2Id)->count())->toBe(1);
    expect(Subscription::query()->where('merchant_id', $m2Id)->count())->toBe(1);
    expect(SpendingLimit::query()->where('merchant_id', $m2Id)->count())->toBe(1);

    $this->getJson('/api/v1/merchants/top')
        ->assertOk()
        ->assertJsonPath('data.0.merchant_id', $m2Id)
        ->assertJsonPath('data.0.total_spend_base', '90.0000');

    // Cross-tenant denial
    $this->actingAs($other);
    $this->deleteJson('/api/v1/spending-limits/'.$limRes->json('data.id'))->assertNotFound();
    $this->deleteJson("/api/v1/merchants/{$m2Id}")->assertNotFound();
});
