<?php

declare(strict_types=1);

use App\Domains\Budgets\Enums\AllocationGroup;
use App\Domains\Budgets\Enums\BudgetCadence;
use App\Domains\Budgets\Enums\BudgetMethodology;
use App\Domains\Budgets\Enums\EnvelopeMovementType;
use App\Domains\Budgets\Enums\RolloverMode;
use App\Domains\Budgets\Models\Budget;
use App\Domains\Budgets\Models\BudgetAllocation;
use App\Domains\Budgets\Models\BudgetEnvelope;
use App\Domains\Budgets\Models\BudgetPeriod;
use App\Domains\Budgets\Models\EnvelopeMovement;
use App\Domains\Identity\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('creates all 5 budget and envelope tables, enforces CHECK constraints, relations, and tenant isolation', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $budget = Budget::query()->create([
        'user_id' => $user->id,
        'name' => 'Monthly Master Budget',
        'methodology' => BudgetMethodology::ZERO_BASED,
        'cadence' => BudgetCadence::MONTHLY,
        'cycle_start_day' => 1,
        'currency_code' => 'USD',
        'default_rollover_mode' => RolloverMode::CARRY_POSITIVE,
    ]);

    // Invalid date range rejected by CHECK (end_date >= start_date)
    expect(fn () => DB::table('budget_periods')->insert([
        'user_id' => $user->id,
        'budget_id' => $budget->id,
        'period_label' => 'Bad Period',
        'start_date' => '2026-12-31',
        'end_date' => '2026-12-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    $period = BudgetPeriod::query()->create([
        'user_id' => $user->id,
        'budget_id' => $budget->id,
        'period_label' => 'Dec 2026',
        'start_date' => '2026-12-01',
        'end_date' => '2026-12-31',
        'expected_income_amount' => '5000.0000',
    ]);

    // Negative planned_amount rejected by CHECK
    expect(fn () => DB::table('budget_allocations')->insert([
        'user_id' => $user->id,
        'budget_period_id' => $period->id,
        'allocation_group' => AllocationGroup::NEEDS->value,
        'planned_amount' => '-10.0000',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    $alloc = BudgetAllocation::query()->create([
        'user_id' => $user->id,
        'budget_period_id' => $period->id,
        'allocation_group' => AllocationGroup::NEEDS,
        'label' => 'Housing',
        'planned_amount' => '1500.0000',
    ]);

    $env = BudgetEnvelope::query()->create([
        'user_id' => $user->id,
        'budget_id' => $budget->id,
        'name' => 'Groceries Envelope',
        'current_balance' => '300.0000',
    ]);

    $mov = EnvelopeMovement::query()->create([
        'user_id' => $user->id,
        'budget_envelope_id' => $env->id,
        'budget_period_id' => $period->id,
        'movement_type' => EnvelopeMovementType::FUND,
        'amount' => '300.0000',
        'movement_date' => '2026-12-01',
        'memo' => 'Initial funding',
    ]);

    expect($budget->periods)->toHaveCount(1);
    expect($period->allocations->first()?->id)->toBe($alloc->id);
    expect($env->movements->first()?->id)->toBe($mov->id);

    // Tenant isolation
    $this->actingAs($other);
    expect(Budget::query()->count())->toBe(0);
    expect(BudgetPeriod::query()->count())->toBe(0);
    expect(BudgetEnvelope::query()->count())->toBe(0);
    $this->actingAs($user);
    expect(Budget::query()->count())->toBe(1);
});
