<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('returns 12-month comparative trends, recurring obligations, and activity profitability', function (): void {
    $this->seed(CurrencySeeder::class);
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/reports/trends')
        ->assertOk()
        ->assertJsonCount(12, 'data.monthly_series')
        ->assertJsonStructure(['data' => ['meta', 'monthly_series', 'mom']]);

    $this->actingAs($user)->getJson('/api/v1/reports/recurring-obligations')
        ->assertOk()
        ->assertJsonStructure(['data' => ['meta', 'total_recurring_outflow', 'obligations']]);

    $this->actingAs($user)->getJson('/api/v1/reports/activity-profitability')
        ->assertOk()
        ->assertJsonStructure(['data' => ['meta', 'activities']]);
});
