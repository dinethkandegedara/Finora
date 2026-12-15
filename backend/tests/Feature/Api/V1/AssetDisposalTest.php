<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Assets\Enums\PledgeStatus;
use App\Domains\Assets\Models\Asset;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('posts realized capital gain and realized capital loss on asset disposal, guards pledged and already-disposed assets, and maintains ledger balance', function (): void {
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

    // 1. Realized Gain: bought 5000, sold 7200 - 200 costs = 7000 net -> gain 2000
    $goldId = (int) $this->postJson('/api/v1/assets', [
        'name' => 'Gold Coin',
        'asset_type' => 'gold_jewellery',
        'currency_code' => 'USD',
        'acquisition_date' => '2025-01-01',
        'acquisition_cost' => '5000.00',
    ])->assertCreated()->json('data.id');

    $this->postJson("/api/v1/assets/{$goldId}/dispose", [
        'disposal_date' => '2026-04-01',
        'sale_price' => '7200.00',
        'selling_costs' => '200.00',
        'receiving_account_id' => $bank->id,
    ])->assertOk()
        ->assertJsonPath('data.realized_gain_loss', '2000.0000')
        ->assertJsonPath('data.status', 'disposed');

    // Double disposal returns 409
    $this->postJson("/api/v1/assets/{$goldId}/dispose", [
        'disposal_date' => '2026-04-02',
        'sale_price' => '100.00',
        'receiving_account_id' => $bank->id,
    ])->assertStatus(409);

    // 2. Realized Loss: bought 4000, sold 2500 -> loss -1500
    $laptopId = (int) $this->postJson('/api/v1/assets', [
        'name' => 'Old Laptop',
        'asset_type' => 'equipment',
        'currency_code' => 'USD',
        'acquisition_date' => '2024-01-01',
        'acquisition_cost' => '4000.00',
    ])->assertCreated()->json('data.id');

    $this->postJson("/api/v1/assets/{$laptopId}/dispose", [
        'disposal_date' => '2026-04-05',
        'sale_price' => '2500.00',
        'receiving_account_id' => $bank->id,
    ])->assertOk()
        ->assertJsonPath('data.realized_gain_loss', '-1500.0000');

    // 3. Pledged asset cannot be disposed (422)
    $pledgedId = (int) $this->postJson('/api/v1/assets', [
        'name' => 'Pledged Chain',
        'asset_type' => 'gold_jewellery',
        'currency_code' => 'USD',
        'acquisition_date' => '2025-01-01',
        'acquisition_cost' => '3000.00',
    ])->assertCreated()->json('data.id');
    Asset::query()->withoutTenantScope()->where('id', $pledgedId)->update(['pledge_status' => PledgeStatus::PLEDGED->value]);

    $this->postJson("/api/v1/assets/{$pledgedId}/dispose", [
        'disposal_date' => '2026-04-06',
        'sale_price' => '3500.00',
        'receiving_account_id' => $bank->id,
    ])->assertUnprocessable();

    // Ledger balanced
    $totals = DB::table('journal_lines')
        ->where('user_id', $user->id)
        ->selectRaw('SUM(debit_base_amount) as d, SUM(credit_base_amount) as c')
        ->first();
    expect((string) $totals->d)->toBe((string) $totals->c);
});
