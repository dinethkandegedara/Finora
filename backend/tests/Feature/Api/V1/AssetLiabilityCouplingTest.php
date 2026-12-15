<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Assets\Enums\PledgeStatus;
use App\Domains\Assets\Models\Asset;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Liabilities\Models\Liability;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('computes mortgage LTV and net equity and automatically syncs Gold Asset pledge_status on Gold Pawn create and redeem', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'LKR']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Bank',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'LKR',
        'opening_balance' => '500000.0000',
        'opening_balance_date' => '2026-01-01',
    ]);

    $this->actingAs($user);

    // 1. Property + Mortgage LTV = 60%, Net Equity = 400,000
    $houseId = (int) $this->postJson('/api/v1/assets', [
        'name' => 'Family House',
        'asset_type' => 'property',
        'currency_code' => 'LKR',
        'acquisition_date' => '2025-01-01',
        'acquisition_cost' => '1000000.00',
    ])->assertCreated()->json('data.id');

    $mortgage = Liability::factory()->create([
        'user_id' => $user->id,
        'currency_code' => 'LKR',
        'principal_original' => '600000.0000',
        'principal_outstanding' => '600000.0000',
    ]);

    $this->postJson("/api/v1/assets/{$houseId}/link-liability", [
        'liability_id' => $mortgage->id,
    ])->assertOk()
        ->assertJsonPath('data.net_equity', '400000.0000')
        ->assertJsonPath('data.ltv_percent', '60.00');

    // 2. Gold Asset <-> Gold Pawn automatic pledge_status sync!
    $goldAssetId = (int) $this->postJson('/api/v1/assets', [
        'name' => '22K Gold Chain',
        'asset_type' => 'gold_jewellery',
        'currency_code' => 'LKR',
        'acquisition_date' => '2025-01-01',
        'acquisition_cost' => '300000.00',
    ])->assertCreated()->json('data.id');

    $pledgeId = (int) $this->postJson('/api/v1/gold-pawns', [
        'lender_name' => 'National Gold Bank',
        'ticket_number' => 'SYNC-GP-1',
        'currency_code' => 'LKR',
        'principal_amount' => '150000.00',
        'interest_rate' => '18.000000',
        'pawn_date' => '2026-01-01',
        'maturity_date' => '2026-07-01',
        'linked_asset_id' => $goldAssetId,
        'items' => [['item_description' => '22K Gold Chain', 'karat_purity' => '22', 'gross_weight_grams' => '18.0']],
    ])->assertCreated()->json('data.id');

    expect(Asset::query()->withoutTenantScope()->findOrFail($goldAssetId)->pledge_status)
        ->toBe(PledgeStatus::PLEDGED);

    // Redeem gold pawn -> asset pledge_status automatically reverts to FREE!
    $this->postJson("/api/v1/gold-pawns/{$pledgeId}/redeem", [
        'financial_account_id' => $bank->id,
        'redemption_date' => '2026-02-01',
    ])->assertOk();

    expect(Asset::query()->withoutTenantScope()->findOrFail($goldAssetId)->pledge_status)
        ->toBe(PledgeStatus::FREE);
});
