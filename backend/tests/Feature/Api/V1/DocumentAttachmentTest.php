<?php

declare(strict_types=1);

use App\Domains\Activities\Models\Vehicle;
use App\Domains\Activities\Models\VehicleServiceRecord;
use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('attaches document polymorphically, is idempotent, detaches without deleting document, and blocks invalid or cross-tenant targets', function (): void {
    $this->seed(\Database\Seeders\CurrencySeeder::class);
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $doc = FinancialDocument::factory()->create(['user_id' => $owner->id]);
    $vehicle = Vehicle::query()->create([
        'user_id' => $owner->id,
        'name' => 'Honda Dio',
        'vehicle_type' => 'scooter',
        'currency_code' => 'USD',
    ]);
    $serviceRecord = VehicleServiceRecord::query()->create([
        'user_id' => $owner->id,
        'vehicle_id' => $vehicle->id,
        'service_date' => now()->format('Y-m-d'),
        'odometer_km' => '1000.0',
        'service_type' => 'engine_oil',
        'cost_amount' => '50.0000',
    ]);

    // Attach to vehicle_service_record
    $this->actingAs($owner)->postJson("/api/v1/documents/{$doc->id}/attachments", [
        'attachable_type' => 'vehicle_service_record',
        'attachable_id' => $serviceRecord->id,
    ])->assertOk();

    // Idempotent duplicate attach
    $this->actingAs($owner)->postJson("/api/v1/documents/{$doc->id}/attachments", [
        'attachable_type' => 'vehicle_service_record',
        'attachable_id' => $serviceRecord->id,
    ])->assertOk();

    // List attachments for target
    $this->actingAs($owner)->getJson("/api/v1/attachments?attachable_type=vehicle_service_record&attachable_id={$serviceRecord->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $doc->id);

    // Detach leaves document safely in vault
    $this->actingAs($owner)->deleteJson("/api/v1/documents/{$doc->id}/attachments", [
        'attachable_type' => 'vehicle_service_record',
        'attachable_id' => $serviceRecord->id,
    ])->assertOk()->assertJsonPath('data.detached', true);

    expect(FinancialDocument::query()->withoutTenantScope()->find($doc->id))->not->toBeNull();

    // Invalid attachable_type rejected with 422
    $this->actingAs($owner)->postJson("/api/v1/documents/{$doc->id}/attachments", [
        'attachable_type' => 'App\\Models\\User',
        'attachable_id' => $owner->id,
    ])->assertStatus(422);

    // Cross-tenant target denied
    $otherVehicle = Vehicle::query()->create([
        'user_id' => $other->id,
        'name' => 'Other Car',
        'vehicle_type' => 'car',
        'currency_code' => 'USD',
    ]);

    $this->actingAs($owner)->postJson("/api/v1/documents/{$doc->id}/attachments", [
        'attachable_type' => 'vehicle',
        'attachable_id' => $otherVehicle->id,
    ])->assertNotFound();
});
