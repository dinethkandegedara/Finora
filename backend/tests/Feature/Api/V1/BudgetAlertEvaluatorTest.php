<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Budgets\Events\BudgetThresholdCrossed;
use App\Domains\Budgets\Models\BudgetPeriod;
use App\Domains\Budgets\Services\BudgetAlertEvaluatorService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Transactions\DTOs\CreateTransactionDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\TransactionPostingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('evaluates warning, exceeded, and day-10 pace alerts while suppressing day-2 pace false alarms and dispatching events', function (): void {
    // Set test clock to Day 2 of a 30-day month (June 2, 2026)
    Carbon::setTestNow(Carbon::create(2026, 6, 2, 12, 0, 0));

    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '5000.0000',
        'opening_balance_date' => '2026-06-01',
    ]);

    $catService = app(CategoryManagementService::class);
    $groceries = $catService->create($user, ['name' => 'Groceries', 'domain_type' => CategoryDomainType::EXPENSE->value]);
    $dining = $catService->create($user, ['name' => 'Dining', 'domain_type' => CategoryDomainType::EXPENSE->value]);
    $transport = $catService->create($user, ['name' => 'Transport', 'domain_type' => CategoryDomainType::EXPENSE->value]);

    $this->actingAs($user);

    $budgetId = (int) $this->postJson('/api/v1/budgets', [
        'name' => 'June Budget',
        'methodology' => 'category',
        'cadence' => 'monthly',
        'currency_code' => 'USD',
    ])->assertCreated()->json('data.id');

    $periodId = (int) $this->getJson("/api/v1/budgets/{$budgetId}/periods")->assertOk()->json('data.0.id');

    // Groceries $1000 (threshold 80%), Dining $200 (threshold 80%), Transport $300 (threshold 80%), Savings $500
    $this->putJson("/api/v1/budget-periods/{$periodId}/allocations", [
        'expected_income_amount' => '3000.00',
        'allocations' => [
            ['category_id' => $groceries->id, 'allocation_group' => 'needs', 'planned_amount' => '1000.00', 'alert_threshold_percent' => 80],
            ['category_id' => $dining->id, 'allocation_group' => 'wants', 'planned_amount' => '200.00', 'alert_threshold_percent' => 80],
            ['category_id' => $transport->id, 'allocation_group' => 'needs', 'planned_amount' => '300.00', 'alert_threshold_percent' => 80],
            ['category_id' => null, 'allocation_group' => 'savings', 'label' => 'Emergency Reserve', 'planned_amount' => '500.00'],
        ],
    ])->assertOk();

    $posting = app(TransactionPostingService::class);

    // On Day 2:
    // - Groceries: $500 (50% of $1000) -> high burn rate, but Day 2 MUST suppress pace_warning!
    // - Dining: $220 (110% of $200) -> exceeded!
    // - Transport: $245 (81.67% of $300) -> warning!
    $posting->create($user, new CreateTransactionDto(
        transactionType: TransactionType::EXPENSE,
        financialAccountId: $bank->id,
        transactionDate: '2026-06-02',
        amount: '500.0000',
        description: 'Bulk Grocery Run',
        categoryId: $groceries->id,
    ));
    $posting->create($user, new CreateTransactionDto(
        transactionType: TransactionType::EXPENSE,
        financialAccountId: $bank->id,
        transactionDate: '2026-06-02',
        amount: '220.0000',
        description: 'Anniversary Dinner',
        categoryId: $dining->id,
    ));
    $posting->create($user, new CreateTransactionDto(
        transactionType: TransactionType::EXPENSE,
        financialAccountId: $bank->id,
        transactionDate: '2026-06-02',
        amount: '245.0000',
        description: 'Monthly Transit Pass',
        categoryId: $transport->id,
    ));

    // Check Day 2 alerts via API: pace_evaluation_active=false, NO pace_warning fired
    $day2Res = $this->getJson("/api/v1/budget-periods/{$periodId}/alerts")->assertOk();
    expect($day2Res->json('data.days_elapsed'))->toBe(2)
        ->and($day2Res->json('data.pace_evaluation_active'))->toBeFalse()
        ->and($day2Res->json('data.alert_counts.exceeded'))->toBe(1)
        ->and($day2Res->json('data.alert_counts.warning'))->toBe(1)
        ->and($day2Res->json('data.alert_counts.pace_warning'))->toBe(0)
        ->and($day2Res->json('data.savings_fulfillment.planned_total'))->toBe('500.0000');

    // Now advance clock to Day 10 (June 10, 2026):
    // Groceries $500 / 10 days * 30 days = $1500.0000 projected > $1000 budget -> pace_warning!
    // Transport $245 / 10 * 30 = $735.0000 projected > $300 budget -> warning + pace_warning!
    Carbon::setTestNow(Carbon::create(2026, 6, 10, 12, 0, 0));

    $day10Res = $this->getJson("/api/v1/budget-periods/{$periodId}/alerts")->assertOk();
    expect($day10Res->json('data.days_elapsed'))->toBe(10)
        ->and($day10Res->json('data.pace_evaluation_active'))->toBeTrue()
        ->and($day10Res->json('data.alert_counts.exceeded'))->toBe(1)
        ->and($day10Res->json('data.alert_counts.warning'))->toBe(1)
        ->and($day10Res->json('data.alert_counts.pace_warning'))->toBe(2);

    $groceriesPace = collect($day10Res->json('data.alerts'))
        ->first(fn (array $a): bool => $a['category_name'] === 'Groceries' && $a['alert_level'] === 'pace_warning');
    expect($groceriesPace)->not->toBeNull()
        ->and($groceriesPace['projected_end_spend'])->toBe('1500.0000')
        ->and($groceriesPace['overrun_amount'])->toBe('500.0000');

    // Verify typed event dispatch when dispatchEvents = true
    Event::fake([BudgetThresholdCrossed::class]);

    /** @var BudgetPeriod $period */
    $period = BudgetPeriod::query()->withoutTenantScope()->findOrFail($periodId);
    app(BudgetAlertEvaluatorService::class)->evaluate($period, true);

    Event::assertDispatchedTimes(BudgetThresholdCrossed::class, 4);
    Event::assertDispatched(BudgetThresholdCrossed::class, fn (BudgetThresholdCrossed $e): bool => $e->categoryName === 'Dining' && $e->alertLevel === 'exceeded');
    Event::assertDispatched(BudgetThresholdCrossed::class, fn (BudgetThresholdCrossed $e): bool => $e->categoryName === 'Groceries' && $e->alertLevel === 'pace_warning');
});
