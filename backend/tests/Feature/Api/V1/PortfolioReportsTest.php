<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('returns debt, asset, budget performance, and goal progress reports', function (): void {
    $this->seed(CurrencySeeder::class);
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/reports/debt')
        ->assertOk()
        ->assertJsonStructure(['data' => ['meta', 'summary', 'liabilities']]);

    $this->actingAs($user)->getJson('/api/v1/reports/assets')
        ->assertOk()
        ->assertJsonStructure(['data' => ['meta', 'summary', 'assets']]);

    $this->actingAs($user)->getJson('/api/v1/reports/budgets')
        ->assertOk()
        ->assertJsonStructure(['data' => ['meta', 'budgets']]);

    $this->actingAs($user)->getJson('/api/v1/reports/goals')
        ->assertOk()
        ->assertJsonStructure(['data' => ['meta', 'summary', 'goals']]);
});
