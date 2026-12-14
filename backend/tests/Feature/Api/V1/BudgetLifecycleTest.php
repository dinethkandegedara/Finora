<?php

declare(strict_types=1);

use App\Domains\Budgets\Enums\BudgetPeriodStatus;
use App\Domains\Budgets\Models\BudgetPeriod;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('generates monthly (incl. Feb leap year), weekly, and 25th-to-24th custom-cycle periods, copies prior allocations, blocks closed-period edits, and enforces tenant isolation', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);
    $other = User::factory()->create();

    $groceries = app(CategoryManagementService::class)->create($user, [
        'name' => 'Groceries',
        'domain_type' => CategoryDomainType::EXPENSE->value,
    ]);

    $this->actingAs($user);

    // 1. Monthly budget -> Feb 2028 leap year (2028-02-01..2028-02-29)
    $monthly = $this->postJson('/api/v1/budgets', [
        'name' => 'Monthly Budget',
        'methodology' => 'category',
        'cadence' => 'monthly',
        'currency_code' => 'USD',
    ])->assertCreated();
    $mId = (int) $monthly->json('data.id');

    $febRes = $this->postJson("/api/v1/budgets/{$mId}/periods/generate", [
        'date' => '2028-02-15',
        'copy_from_previous' => false,
        'expected_income_amount' => '4000.00',
    ])->assertCreated()
        ->assertJsonPath('data.start_date', '2028-02-01')
        ->assertJsonPath('data.end_date', '2028-02-29');

    $febPeriodId = (int) $febRes->json('data.id');

    // Upsert allocation on Feb 2028
    $this->putJson("/api/v1/budget-periods/{$febPeriodId}/allocations", [
        'expected_income_amount' => '4500.00',
        'allocations' => [
            [
                'category_id' => $groceries->id,
                'allocation_group' => 'needs',
                'planned_amount' => '600.00',
                'alert_threshold_percent' => 85,
            ],
        ],
    ])->assertOk()
        ->assertJsonPath('data.total_allocated_amount', '600.0000')
        ->assertJsonPath('data.expected_income_amount', '4500.0000');

    // Generate Mar 2028 with copy_from_previous=true -> copies Groceries 600.00!
    $this->postJson("/api/v1/budgets/{$mId}/periods/generate", [
        'date' => '2028-03-10',
        'copy_from_previous' => true,
    ])->assertCreated()
        ->assertJsonPath('data.start_date', '2028-03-01')
        ->assertJsonPath('data.end_date', '2028-03-31')
        ->assertJsonPath('data.total_allocated_amount', '600.0000')
        ->assertJsonCount(1, 'data.allocations');

    // Closed period immutability -> 409
    BudgetPeriod::query()->whereKey($febPeriodId)->update(['status' => BudgetPeriodStatus::CLOSED->value]);
    $this->putJson("/api/v1/budget-periods/{$febPeriodId}/allocations", [
        'allocations' => [['category_id' => $groceries->id, 'planned_amount' => '999.00']],
    ])->assertStatus(409);

    // 2. Weekly budget (Mon-Sun)
    $weekly = $this->postJson('/api/v1/budgets', [
        'name' => 'Weekly Pocket',
        'methodology' => 'flexible',
        'cadence' => 'weekly',
        'currency_code' => 'USD',
    ])->assertCreated();
    $wId = (int) $weekly->json('data.id');

    $this->postJson("/api/v1/budgets/{$wId}/periods/generate", ['date' => '2026-12-16'])
        ->assertCreated()
        ->assertJsonPath('data.start_date', '2026-12-14')
        ->assertJsonPath('data.end_date', '2026-12-20');

    // 3. Custom Payday Cycle (25th to 24th)
    $custom = $this->postJson('/api/v1/budgets', [
        'name' => 'Payday 25th Cycle',
        'methodology' => 'zero_based',
        'cadence' => 'custom_cycle',
        'cycle_start_day' => 25,
        'currency_code' => 'USD',
    ])->assertCreated();
    $cId = (int) $custom->json('data.id');

    $this->postJson("/api/v1/budgets/{$cId}/periods/generate", ['date' => '2026-12-10'])
        ->assertCreated()
        ->assertJsonPath('data.start_date', '2026-11-25')
        ->assertJsonPath('data.end_date', '2026-12-24');

    // Cross-tenant denial
    $this->actingAs($other);
    $this->getJson("/api/v1/budgets/{$mId}/periods")->assertNotFound();
    $this->putJson("/api/v1/budget-periods/{$febPeriodId}/allocations", ['allocations' => []])->assertNotFound();
});
