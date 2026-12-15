<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Liabilities\Models\Liability;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('handles existing_owned (50% ownership), cash_purchase, financed_purchase, anti-double-counting guard, immutable acquisition_cost, and tenant isolation', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'LKR']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);
    $other = User::factory()->create();

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Bank',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'LKR',
        'opening_balance' => '500000.0000',
        'opening_balance_date' => '2026-01-01',
    ]);

    $this->actingAs($user);

    // 1. Existing owned with 50% ownership
    $propRes = $this->postJson('/api/v1/assets', [
        'name' => 'Co-owned Land',
        'asset_type' => 'property',
        'currency_code' => 'LKR',
        'acquisition_date' => '2025-01-01',
        'acquisition_cost' => '1000000.00',
        'ownership_percentage' => '50.000',
        'acquisition_mode' => 'existing_owned',
    ])->assertCreated();

    $propId = (int) $propRes->json('data.id');
    expect($propRes->json('data.owned_valuation'))->toBe('500000.0000');

    // 2. Cash purchase
    $this->postJson('/api/v1/assets', [
        'name' => 'MacBook Pro',
        'asset_type' => 'equipment',
        'currency_code' => 'LKR',
        'acquisition_date' => '2026-01-10',
        'acquisition_cost' => '100000.00',
        'acquisition_mode' => 'cash_purchase',
        'payment_account_id' => $bank->id,
    ])->assertCreated();
    expect($bank->refresh()->current_balance)->toBe('400000.0000');

    // 3. Financed purchase (700k motorcycle = 200k down + 500k lease)
    $lease = Liability::factory()->create([
        'user_id' => $user->id,
        'currency_code' => 'LKR',
        'principal_original' => '500000.0000',
        'principal_outstanding' => '500000.0000',
    ]);
    $bikeRes = $this->postJson('/api/v1/assets', [
        'name' => 'Honda Motorcycle',
        'asset_type' => 'vehicle',
        'currency_code' => 'LKR',
        'acquisition_date' => '2026-01-15',
        'acquisition_cost' => '700000.00',
        'acquisition_mode' => 'financed_purchase',
        'payment_account_id' => $bank->id,
        'down_payment_amount' => '200000.00',
        'linked_liability_id' => $lease->id,
    ])->assertCreated();

    expect($bank->refresh()->current_balance)->toBe('200000.0000')
        ->and($lease->refresh()->linked_asset_id)->toBe((int) $bikeRes->json('data.id'));

    // 4. Anti-double-counting guard rejects linking a bank account to a vehicle
    $this->postJson('/api/v1/assets', [
        'name' => 'Invalid Linked Vehicle',
        'asset_type' => 'vehicle',
        'currency_code' => 'LKR',
        'acquisition_date' => '2026-01-20',
        'acquisition_cost' => '100000.00',
        'linked_financial_account_id' => $bank->id,
    ])->assertUnprocessable();

    // 5. Immutable acquisition_cost preserved on PATCH
    $this->patchJson("/api/v1/assets/{$propId}", [
        'name' => 'Co-owned Land Updated',
        'acquisition_cost' => '999.00',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Co-owned Land Updated')
        ->assertJsonPath('data.acquisition_cost', '1000000.0000');

    // Ledger balanced
    $totals = DB::table('journal_lines')
        ->where('user_id', $user->id)
        ->selectRaw('SUM(debit_base_amount) as d, SUM(credit_base_amount) as c')
        ->first();
    expect((string) $totals->d)->toBe((string) $totals->c);

    // Cross-tenant denial
    $this->actingAs($other);
    $this->getJson("/api/v1/assets/{$propId}")->assertNotFound();
});
