<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('computes deterministic financial health ratios and composite health score', function (): void {
    $this->seed(CurrencySeeder::class);
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/reports/financial-ratios')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'meta',
                'health_score',
                'health_band',
                'ratios' => [
                    'savings_rate_pct',
                    'debt_to_asset_ratio_pct',
                    'liquid_runway_months',
                    'fixed_obligation_ratio_pct',
                ],
            ],
        ]);
});
