<?php

declare(strict_types=1);

use App\Domains\Assets\Enums\AssetType;
use App\Domains\Assets\Enums\CostBasisMethod;
use App\Domains\Assets\Enums\ValuationMethod;
use App\Domains\Assets\Models\Asset;
use App\Domains\Assets\Models\AssetValuation;
use App\Domains\Assets\Models\InvestmentHolding;
use App\Domains\Assets\Models\InvestmentLot;
use App\Domains\Assets\Models\NetWorthSnapshot;
use App\Domains\Assets\Policies\AssetPolicy;
use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Models\Liability;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('creates all 5 asset/investment/net-worth tables, enforces CHECK constraints, wires liability FK, and isolates tenants', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $asset = Asset::factory()->create([
        'user_id' => $user->id,
        'name' => 'Apple Inc.',
        'asset_type' => AssetType::STOCK,
        'is_liquid' => true,
    ])->refresh();

    // ownership_percentage > 100 or <= 0 rejected by CHECK
    expect(fn () => Asset::factory()->create(['user_id' => $user->id, 'ownership_percentage' => '101.000']))
        ->toThrow(QueryException::class);
    expect(fn () => Asset::factory()->create(['user_id' => $user->id, 'ownership_percentage' => '0.000']))
        ->toThrow(QueryException::class);

    AssetValuation::query()->create([
        'user_id' => $user->id,
        'asset_id' => $asset->id,
        'valuation_date' => '2026-01-01',
        'valued_amount' => '25000.0000',
        'valuation_method' => ValuationMethod::ACQUISITION,
    ]);

    $holding = InvestmentHolding::query()->create([
        'user_id' => $user->id,
        'asset_id' => $asset->id,
        'ticker_symbol' => 'AAPL',
        'exchange_name' => 'NASDAQ',
        'cost_basis_method' => CostBasisMethod::FIFO,
        'total_quantity' => '10.0000000000',
        'average_unit_cost' => '200.00000000',
        'latest_unit_price' => '210.00000000',
    ]);

    InvestmentLot::query()->create([
        'user_id' => $user->id,
        'investment_holding_id' => $holding->id,
        'lot_date' => '2026-01-01',
        'quantity' => '10.0000000000',
        'remaining_quantity' => '10.0000000000',
        'unit_cost' => '200.00000000',
    ]);

    NetWorthSnapshot::query()->create([
        'user_id' => $user->id,
        'snapshot_date' => '2026-01-31',
        'base_currency_code' => 'USD',
        'liquid_accounts_base' => '10000.0000',
        'investments_base' => '2100.0000',
        'physical_assets_base' => '0.0000',
        'receivables_base' => '0.0000',
        'total_assets_base' => '12100.0000',
        'total_liabilities_base' => '0.0000',
        'net_worth_base' => '12100.0000',
        'liquid_net_worth_base' => '12100.0000',
    ]);

    // Liability FK linkage
    $loan = Liability::factory()->create(['user_id' => $user->id, 'linked_asset_id' => $asset->id]);
    expect($asset->linkedLiabilities)->toHaveCount(1)
        ->and($asset->linkedLiabilities->first()?->id)->toBe($loan->id);

    // Tenant isolation & policy
    $this->actingAs($other);
    expect(Asset::query()->count())->toBe(0)
        ->and(InvestmentHolding::query()->count())->toBe(0)
        ->and(NetWorthSnapshot::query()->count())->toBe(0);
    expect((new AssetPolicy)->view($other, $asset))->toBeFalse()
        ->and((new AssetPolicy)->view($user, $asset))->toBeTrue();
});
