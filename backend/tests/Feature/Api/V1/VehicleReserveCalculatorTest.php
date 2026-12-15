<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('calculates deterministic per-kilometre maintenance reserve across vehicle components', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    $vRes = $this->actingAs($user)
        ->postJson('/api/v1/vehicles', [
            'name' => 'Delivery Scooter',
            'vehicle_type' => 'scooter',
            'currency_code' => 'USD',
            'current_odometer_km' => '5000.00',
        ])
        ->assertCreated();
    $vehicleId = (int) $vRes->json('data.id');

    // Engine oil: $30 / 3000 km = $0.0100/km
    $this->actingAs($user)->postJson("/api/v1/vehicles/{$vehicleId}/component-rules", [
        'component_type' => 'engine_oil',
        'interval_km' => '3000.00',
        'estimated_replacement_cost' => '30.00',
    ])->assertCreated();

    // Tyres: $100 / 10000 km = $0.0100/km -> Total = $0.0200/km ($20 per 1000 km)
    $this->actingAs($user)->postJson("/api/v1/vehicles/{$vehicleId}/component-rules", [
        'component_type' => 'tyres',
        'interval_km' => '10000.00',
        'estimated_replacement_cost' => '100.00',
    ])->assertCreated();

    $this->actingAs($user)
        ->getJson("/api/v1/vehicles/{$vehicleId}/reserve-calculator")
        ->assertOk()
        ->assertJsonPath('data.maintenance_reserve_per_km', '0.0200')
        ->assertJsonPath('data.recommended_reserve_per_1000km', '20.0000');
});
