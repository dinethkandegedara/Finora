<?php

declare(strict_types=1);

use App\Domains\Assets\Models\Asset;
use App\Domains\Assets\Services\AssetValuationService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('records non-destructive valuations without letting backdated appraisals overwrite newer values, enforces salvage floor on depreciation, and isolates tenants', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);
    $other = User::factory()->create();

    $this->actingAs($user);

    $assetId = (int) $this->postJson('/api/v1/assets', [
        'name' => 'Delivery Van',
        'asset_type' => 'vehicle',
        'currency_code' => 'USD',
        'acquisition_date' => '2024-01-01',
        'acquisition_cost' => '30000.00',
        'depreciation_method' => 'straight_line',
        'useful_life_months' => 60,
        'salvage_value' => '6000.00',
    ])->assertCreated()->json('data.id');

    // 1. Record 2026-06-01 appraisal = 22,000 -> updates current_valuation
    $this->postJson("/api/v1/assets/{$assetId}/valuations", [
        'valuation_date' => '2026-06-01',
        'valued_amount' => '22000.00',
        'notes' => 'Market appraisal',
    ])->assertCreated()
        ->assertJsonPath('data.current_valuation', '22000.0000');

    // 2. Backfill older 2025-01-01 appraisal = 26,000 -> MUST NOT overwrite 2026-06-01 current_valuation!
    $this->postJson("/api/v1/assets/{$assetId}/valuations", [
        'valuation_date' => '2025-01-01',
        'valued_amount' => '26000.00',
        'notes' => 'Historical backfill',
    ])->assertCreated()
        ->assertJsonPath('data.current_valuation', '22000.0000');

    // 3. Straight-line depreciation after 30 months = 30000 - (24000/60)*30 = 18000; after 100 months floored at salvage 6000!
    /** @var Asset $asset */
    $asset = Asset::query()->withoutTenantScope()->findOrFail($assetId);
    $valService = app(AssetValuationService::class);
    expect($valService->calculateDepreciatedValueAsOf($asset, '2026-07-01'))->toBe('18000.0000')
        ->and($valService->calculateDepreciatedValueAsOf($asset, '2035-01-01'))->toBe('6000.0000')
        ->and($valService->resolveValuationAsOf($asset, '2025-06-01'))->toBe('26000.0000');

    $this->getJson("/api/v1/assets/{$assetId}/depreciation-schedule")
        ->assertOk()
        ->assertJsonPath('data.salvage_value', '6000.0000');

    // Cross-tenant denial
    $this->actingAs($other);
    $this->getJson("/api/v1/assets/{$assetId}/valuations")->assertNotFound();
});
