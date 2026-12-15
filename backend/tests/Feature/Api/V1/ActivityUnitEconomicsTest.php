<?php

declare(strict_types=1);

use App\Domains\Activities\Models\ActivitySummary;
use App\Domains\Activities\Models\IncomeActivity;
use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('computes deterministic cost per km, net profit per hour, and profit margin for an activity', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    $activity = IncomeActivity::factory()->create([
        'user_id' => $user->id,
        'currency_code' => 'USD',
    ]);

    ActivitySummary::query()->create([
        'user_id' => $user->id,
        'income_activity_id' => $activity->id,
        'period_start_date' => '2026-12-01',
        'period_end_date' => '2026-12-07',
        'gross_revenue' => '500.0000',
        'operating_costs' => '100.0000',
        'distance_km' => '200.00',
        'working_hours' => '20.00',
        'trip_or_job_count' => 40,
    ]);

    $this->actingAs($user)
        ->getJson("/api/v1/activities/{$activity->id}/unit-economics")
        ->assertOk()
        ->assertJsonPath('data.net_profit', '400.0000')
        ->assertJsonPath('data.profit_margin_percent', '80.00')
        ->assertJsonPath('data.cost_per_km', '0.5000')
        ->assertJsonPath('data.net_profit_per_hour', '20.0000');
});
