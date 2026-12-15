<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates a vehicle, enforces monotonic odometer readings, and logs fuel fills', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();

    $vRes = $this->actingAs($user)
        ->postJson('/api/v1/vehicles', [
            'name' => 'Honda Dio Scooter',
            'vehicle_type' => 'scooter',
            'currency_code' => 'USD',
            'current_odometer_km' => '15000.00',
            'fuel_type' => 'petrol',
        ])
        ->assertCreated();
    $vehicleId = (int) $vRes->json('data.id');

    // Backward odometer rejected with 422
    $this->actingAs($user)
        ->postJson("/api/v1/vehicles/{$vehicleId}/odometer", [
            'recorded_date' => '2026-12-15',
            'odometer_km' => '14900.00',
        ])
        ->assertStatus(422);

    // Valid odometer update
    $this->actingAs($user)
        ->postJson("/api/v1/vehicles/{$vehicleId}/odometer", [
            'recorded_date' => '2026-12-15',
            'odometer_km' => '15250.00',
        ])
        ->assertCreated();

    // Fuel log advances odometer to 15400.00
    $this->actingAs($user)
        ->postJson("/api/v1/vehicles/{$vehicleId}/fuel", [
            'fill_date' => '2026-12-16',
            'odometer_km' => '15400.00',
            'liters' => '4.500',
            'total_cost' => '8.50',
        ])
        ->assertCreated();

    $this->actingAs($user)
        ->getJson("/api/v1/vehicles/{$vehicleId}")
        ->assertOk()
        ->assertJsonPath('data.current_odometer_km', '15400.00');
});
