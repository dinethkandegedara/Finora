<?php

declare(strict_types=1);

use App\Domains\Goals\Enums\GoalType;
use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Models\Liability;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('calculates emergency fund readiness with zero-history fallback and syncs debt_free goal from linked liability', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();

    // Zero expense history -> requires_manual_baseline = true, months_covered = null
    $this->actingAs($user)
        ->getJson('/api/v1/goals/emergency-fund/readiness')
        ->assertOk()
        ->assertJsonPath('data.requires_manual_baseline', true)
        ->assertJsonPath('data.months_covered', null);

    // Linked liability with 10000 original and 4000 outstanding -> 6000 repaid
    $liability = Liability::factory()->create([
        'user_id' => $user->id,
        'currency_code' => 'USD',
        'principal_original' => '10000.0000',
        'principal_outstanding' => '4000.0000',
    ]);

    $goal = FinancialGoal::factory()->create([
        'user_id' => $user->id,
        'name' => 'Pay Off Car Loan',
        'goal_type' => GoalType::DebtFree,
        'currency_code' => 'USD',
        'target_amount' => '10000.0000',
        'current_amount' => '0.0000',
        'linked_liability_id' => $liability->id,
    ]);

    $this->actingAs($user)
        ->getJson("/api/v1/goals/{$goal->id}")
        ->assertOk()
        ->assertJsonPath('data.current_amount', '6000.0000')
        ->assertJsonPath('data.target_amount', '10000.0000');
});
