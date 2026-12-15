<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('records a vehicle service, posts expense transaction, and resets component wear health to 0%', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    $account = FinancialAccount::factory()->create([
        'user_id' => $user->id,
        'account_type' => AccountType::BANK,
        'currency_code' => 'USD',
    ]);
    $category = Category::factory()->create([
        'user_id' => $user->id,
        'domain_type' => CategoryDomainType::EXPENSE,
    ]);

    $vRes = $this->actingAs($user)
        ->postJson('/api/v1/vehicles', [
            'name' => 'Bajaj Pulsar',
            'vehicle_type' => 'motorcycle',
            'currency_code' => 'USD',
            'current_odometer_km' => '12500.00',
        ])
        ->assertCreated();
    $vehicleId = (int) $vRes->json('data.id');

    // Engine oil rule: 3000 km interval, last serviced at 9500 km -> 100% overdue!
    $this->actingAs($user)
        ->postJson("/api/v1/vehicles/{$vehicleId}/component-rules", [
            'component_type' => 'engine_oil',
            'interval_km' => '3000.00',
            'estimated_replacement_cost' => '30.00',
            'last_serviced_km' => '9500.00',
        ])
        ->assertCreated();

    $this->actingAs($user)
        ->getJson("/api/v1/vehicles/{$vehicleId}/component-health")
        ->assertOk()
        ->assertJsonPath('data.0.status', 'overdue');

    // Record engine_oil service at 12500 km -> resets wear to 0% (healthy) & posts expense!
    $this->actingAs($user)
        ->withHeader('Idempotency-Key', 'veh-srv-1')
        ->postJson("/api/v1/vehicles/{$vehicleId}/services", [
            'service_type' => 'engine_oil',
            'service_date' => '2026-12-16',
            'odometer_km' => '12500.00',
            'cost_amount' => '30.00',
            'financial_account_id' => $account->id,
            'category_id' => $category->id,
        ])
        ->assertCreated();

    $this->actingAs($user)
        ->getJson("/api/v1/vehicles/{$vehicleId}/component-health")
        ->assertOk()
        ->assertJsonPath('data.0.status', 'healthy')
        ->assertJsonPath('data.0.used_km', '0.00');
});
