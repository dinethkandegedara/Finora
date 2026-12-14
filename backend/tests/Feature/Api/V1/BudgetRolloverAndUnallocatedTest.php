<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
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

it('executes all 4 rollover modes (reset, carry_positive, carry_both with deficit, sweep_to_savings), guards double-close 409, and computes exact Unallocated Funds', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);
    $other = User::factory()->create();

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '1000.0000',
        'opening_balance_date' => Carbon::today()->startOfMonth()->toDateString(),
        'include_in_budget_pool' => true,
    ]);

    $catService = app(CategoryManagementService::class);
    $cReset = $catService->create($user, ['name' => 'Fun', 'domain_type' => CategoryDomainType::EXPENSE->value]);
    $cPos = $catService->create($user, ['name' => 'Groceries', 'domain_type' => CategoryDomainType::EXPENSE->value]);
    $cBoth = $catService->create($user, ['name' => 'Fuel', 'domain_type' => CategoryDomainType::EXPENSE->value]);
    $cSweep = $catService->create($user, ['name' => 'Dining', 'domain_type' => CategoryDomainType::EXPENSE->value]);

    $this->actingAs($user);

    $budgetId = (int) $this->postJson('/api/v1/budgets', [
        'name' => 'Master Budget',
        'methodology' => 'category',
        'currency_code' => 'USD',
    ])->assertCreated()->json('data.id');

    $periodId = (int) $this->getJson("/api/v1/budgets/{$budgetId}/periods")->json('data.0.id');

    // Create Savings Envelope & fund $200 -> Unallocated = 1000 - 200 = 800
    $savEnvId = (int) $this->postJson("/api/v1/budgets/{$budgetId}/envelopes", ['name' => 'Savings Envelope'])
        ->assertCreated()->json('data.id');
    $this->postJson("/api/v1/budget-envelopes/{$savEnvId}/fund", ['amount' => '200.00'])->assertOk();

    $this->getJson('/api/v1/budgets/unallocated-funds')
        ->assertOk()
        ->assertJsonPath('data.budgetable_liquid_pool_base', '1000.0000')
        ->assertJsonPath('data.total_envelopes_base', '200.0000')
        ->assertJsonPath('data.unallocated_funds_base', '800.0000')
        ->assertJsonPath('data.is_over_allocated', false);

    // Allocations: each $100 with different rollover modes
    $this->putJson("/api/v1/budget-periods/{$periodId}/allocations", [
        'allocations' => [
            ['category_id' => $cReset->id, 'planned_amount' => '100.00', 'rollover_mode_override' => 'reset'],
            ['category_id' => $cPos->id, 'planned_amount' => '100.00', 'rollover_mode_override' => 'carry_positive'],
            ['category_id' => $cBoth->id, 'planned_amount' => '100.00', 'rollover_mode_override' => 'carry_both'],
            ['category_id' => $cSweep->id, 'planned_amount' => '100.00', 'rollover_mode_override' => 'sweep_to_savings'],
        ],
    ])->assertOk();

    $today = Carbon::today()->toDateString();
    $posting = app(TransactionPostingService::class);
    // Fun: spend 50 -> variance +50 -> reset = 0
    $posting->create($user, new CreateTransactionDto(TransactionType::EXPENSE, $bank->id, $today, '50.00', 'Fun', categoryId: $cReset->id));
    // Groceries: spend 70 -> variance +30 -> carry_positive = +30
    $posting->create($user, new CreateTransactionDto(TransactionType::EXPENSE, $bank->id, $today, '70.00', 'Groceries', categoryId: $cPos->id));
    // Fuel: spend 125 -> variance -25 -> carry_both = -25
    $posting->create($user, new CreateTransactionDto(TransactionType::EXPENSE, $bank->id, $today, '125.00', 'Fuel', categoryId: $cBoth->id));
    // Dining: spend 60 -> variance +40 -> sweep_to_savings = +40 to Savings Envelope!
    $posting->create($user, new CreateTransactionDto(TransactionType::EXPENSE, $bank->id, $today, '60.00', 'Dining', categoryId: $cSweep->id));

    // Close & rollover
    $closeRes = $this->postJson("/api/v1/budget-periods/{$periodId}/close", [
        'savings_envelope_id' => $savEnvId,
    ])->assertOk()
        ->assertJsonPath('data.closed_period.status', 'closed')
        ->assertJsonPath('data.total_rollover_in', '5.0000') // +30 - 25 = +5
        ->assertJsonPath('data.total_sweep_to_savings', '40.0000');

    $nextAllocs = collect($closeRes->json('data.next_period.allocations'))->keyBy('category_id');
    expect($nextAllocs[$cReset->id]['rollover_in_amount'])->toBe('0.0000');
    expect($nextAllocs[$cPos->id]['rollover_in_amount'])->toBe('30.0000');
    expect($nextAllocs[$cBoth->id]['rollover_in_amount'])->toBe('-25.0000');
    expect($nextAllocs[$cSweep->id]['rollover_in_amount'])->toBe('0.0000');

    // Savings envelope balance increased from 200 -> 240
    $this->getJson("/api/v1/budgets/{$budgetId}/envelopes")
        ->assertOk()
        ->assertJsonPath('data.0.current_balance', '240.0000');

    // Double-close blocked with 409
    $this->postJson("/api/v1/budget-periods/{$periodId}/close")->assertStatus(409);

    // Cross-tenant denial
    $this->actingAs($other);
    $this->getJson("/api/v1/budget-periods/{$periodId}/preview-close")->assertNotFound();
});
