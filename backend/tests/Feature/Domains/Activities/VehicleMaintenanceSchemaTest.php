<?php

declare(strict_types=1);

use App\Domains\Activities\Models\Vehicle;
use App\Domains\Activities\Models\VehicleComponentRule;
use App\Domains\Activities\Models\VehicleServiceRecord;
use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('persists vehicle service records and component wear rules', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    $vehicle = Vehicle::query()->create([
        'user_id' => $user->id,
        'name' => 'Yamaha FZ',
        'vehicle_type' => 'motorcycle',
        'currency_code' => 'USD',
        'current_odometer_km' => '10000.00',
    ]);

    $rule = VehicleComponentRule::query()->create([
        'user_id' => $user->id,
        'vehicle_id' => $vehicle->id,
        'component_type' => 'engine_oil',
        'interval_km' => '3000.00',
        'estimated_replacement_cost' => '25.0000',
        'last_serviced_km' => '9000.00',
        'last_serviced_date' => '2026-11-01',
    ]);

    $record = VehicleServiceRecord::query()->create([
        'user_id' => $user->id,
        'vehicle_id' => $vehicle->id,
        'service_type' => 'engine_oil',
        'service_date' => '2026-12-15',
        'odometer_km' => '10000.00',
        'cost_amount' => '25.0000',
    ]);

    expect($vehicle->componentRules)->toHaveCount(1);
    expect($vehicle->serviceRecords)->toHaveCount(1);
    expect($rule->component_type)->toBe('engine_oil');
    expect($record->service_type)->toBe('engine_oil');
});
