<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Assets\Enums\PledgeStatus;
use App\Domains\Assets\Models\Asset;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('computes deduplicated Net Worth and Liquid Net Worth with ownership %, excludes pledged gold from liquid net worth, and captures snapshots', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '10000.0000',
        'opening_balance_date' => '2026-01-01',
    ]);

    $this->actingAs($user);

    // 1. 50%-owned property worth 100,000 -> owned = 50,000 (illiquid)
    $this->postJson('/api/v1/assets', [
        'name' => 'Co-owned Condo',
        'asset_type' => 'property',
        'currency_code' => 'USD',
        'acquisition_date' => '2025-01-01',
        'acquisition_cost' => '100000.00',
        'ownership_percentage' => '50.000',
        'is_liquid' => false,
    ])->assertCreated();

    // 2. Pledged gold worth 5,000 (is_liquid=true, but pledged -> excluded from liquid net worth!)
    $goldId = (int) $this->postJson('/api/v1/assets', [
        'name' => 'Pledged Gold',
        'asset_type' => 'gold_jewellery',
        'currency_code' => 'USD',
        'acquisition_date' => '2025-01-01',
        'acquisition_cost' => '5000.00',
        'is_liquid' => true,
    ])->assertCreated()->json('data.id');
    Asset::query()->withoutTenantScope()->where('id', $goldId)->update(['pledge_status' => PledgeStatus::PLEDGED->value]);

    // 3. Stock buy 2,000 from bank -> bank drops to 8,000, investments = 2,000 (total liquid = 10,000, zero double-counting!)
    $this->postJson('/api/v1/investments/buy', [
        'financial_account_id' => $bank->id,
        'name' => 'VTI ETF',
        'asset_type' => 'stock',
        'ticker_symbol' => 'VTI',
        'trade_date' => '2026-01-10',
        'quantity' => '10',
        'unit_price' => '200',
    ])->assertCreated();

    // 4. Active loan of 15,000
    $this->postJson('/api/v1/liabilities', [
        'name' => 'Term Loan',
        'liability_type' => 'personal_loan',
        'currency_code' => 'USD',
        'principal_original' => '15000.00',
        'interest_convention' => 'reducing_balance',
        'interest_rate' => '10',
        'term_periods' => 12,
        'start_date' => '2026-01-01',
        'is_existing_liability' => true,
    ])->assertCreated();

    // Totals:
    // liquid_accounts = 8,000; investments = 2,000; physical = 55,000 (50k + 5k); total_assets = 65,000
    // liabilities = 15,000 -> net_worth = 50,000; liquid_net_worth = (8,000 + 2,000) - 15,000 = -5,000
    $this->getJson('/api/v1/net-worth/current')
        ->assertOk()
        ->assertJsonPath('data.liquid_accounts_base', '8000.0000')
        ->assertJsonPath('data.investments_base', '2000.0000')
        ->assertJsonPath('data.physical_assets_base', '55000.0000')
        ->assertJsonPath('data.total_assets_base', '65000.0000')
        ->assertJsonPath('data.total_liabilities_base', '15000.0000')
        ->assertJsonPath('data.net_worth_base', '50000.0000')
        ->assertJsonPath('data.liquid_net_worth_base', '-5000.0000');

    // Capture snapshot & read history
    $this->postJson('/api/v1/net-worth/snapshots', ['snapshot_date' => '2026-01-31'])
        ->assertCreated()
        ->assertJsonPath('data.net_worth_base', '50000.0000');

    $this->getJson('/api/v1/net-worth/history')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});
