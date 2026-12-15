<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Assets\Enums\AssetStatus;
use App\Domains\Assets\Enums\AssetType;
use App\Domains\Assets\Enums\DepreciationMethod;
use App\Domains\Assets\Enums\PledgeStatus;
use App\Domains\Assets\Models\Asset;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Enums\LedgerAccountType;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Models\LedgerAccount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Asset>
 */
class AssetFactory extends Factory
{
    protected $model = Asset::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'ledger_account_id' => function (array $attrs): int {
                return LedgerAccount::query()->withoutTenantScope()->create([
                    'user_id' => $attrs['user_id'],
                    'code' => 'AST-'.strtoupper(Str::random(8)),
                    'name' => 'Factory Asset',
                    'account_type' => LedgerAccountType::ASSET,
                    'normal_balance' => NormalBalance::DEBIT,
                    'currency_code' => 'USD',
                    'system_key' => null,
                    'is_system' => false,
                    'is_active' => true,
                ])->id;
            },
            'name' => 'Family Sedan',
            'asset_type' => AssetType::VEHICLE,
            'currency_code' => 'USD',
            'acquisition_date' => '2026-01-01',
            'acquisition_cost' => '25000.0000',
            'current_valuation' => '25000.0000',
            'last_valued_at' => '2026-01-01',
            'ownership_percentage' => '100.000',
            'depreciation_method' => DepreciationMethod::NONE,
            'salvage_value' => '0.0000',
            'is_liquid' => false,
            'pledge_status' => PledgeStatus::FREE,
            'status' => AssetStatus::ACTIVE,
        ];
    }
}
