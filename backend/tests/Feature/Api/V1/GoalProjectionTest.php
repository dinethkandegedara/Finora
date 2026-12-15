<?php

declare(strict_types=1);

use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Identity\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('computes stalled, behind_schedule, on_track, ahead_of_schedule and simulated monthly contribution projections', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    $targetDate = CarbonImmutable::today()->addMonths(10)->format('Y-m-d');

    $goal = FinancialGoal::factory()->create([
        'user_id' => $user->id,
        'currency_code' => 'USD',
        'target_amount' => '10000.0000',
        'current_amount' => '0.0000',
        'target_date' => $targetDate,
        'planned_monthly_contribution' => '0.0000',
    ]);

    // Zero pace -> stalled
    $this->actingAs($user)
        ->getJson("/api/v1/goals/{$goal->id}/projection")
        ->assertOk()
        ->assertJsonPath('data.pace_status', 'stalled')
        ->assertJsonPath('data.projected_completion_date', null);

    // Simulated 500/mo -> behind_schedule (needs ~1000/mo)
    $this->actingAs($user)
        ->getJson("/api/v1/goals/{$goal->id}/projection?simulated_monthly_contribution=500")
        ->assertOk()
        ->assertJsonPath('data.pace_status', 'behind_schedule')
        ->assertJsonPath('data.projected_months_to_complete', 20);

    // Simulated 2000/mo -> ahead_of_schedule (5 months)
    $this->actingAs($user)
        ->getJson("/api/v1/goals/{$goal->id}/projection?simulated_monthly_contribution=2000")
        ->assertOk()
        ->assertJsonPath('data.pace_status', 'ahead_of_schedule')
        ->assertJsonPath('data.projected_months_to_complete', 5);
});
