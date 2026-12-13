<?php

declare(strict_types=1);

use App\Domains\Identity\Services\UserProvisioningService;
use App\Domains\Ledger\Models\ExchangeRate;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('aggregates mixed LKR, USD, Credit Card, and Fixed Deposit balances and flags missing FX warnings', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Summary User',
        'email' => 'summary@example.com',
        'password' => 'StrongPass#2026!',
        'base_currency_code' => 'LKR',
    ]);
    $token = $user->createToken('Browser')->plainTextToken;

    ExchangeRate::query()->create([
        'user_id' => null, 'from_currency_code' => 'USD', 'to_currency_code' => 'LKR', 'rate' => '300.0000000000', 'rate_date' => '2026-12-01', 'source' => 'system_feed',
    ]);

    // 1. LKR Savings: +100,000 (liquid, budgetable)
    $this->withToken($token)->postJson('/api/v1/financial-accounts', [
        'name' => 'Savings', 'account_type' => 'savings', 'currency_code' => 'LKR', 'opening_balance' => '100000.00', 'opening_balance_date' => '2026-12-01',
    ])->assertCreated();

    // 2. USD Foreign: +100 USD = +30,000 LKR (liquid, budgetable)
    $this->withToken($token)->postJson('/api/v1/financial-accounts', [
        'name' => 'USD Wallet', 'account_type' => 'foreign_currency', 'currency_code' => 'USD', 'opening_balance' => '100.00', 'opening_balance_date' => '2026-12-01',
    ])->assertCreated();

    // 3. Fixed Deposit: +200,000 LKR (non-liquid, non-budgetable)
    $this->withToken($token)->postJson('/api/v1/financial-accounts', [
        'name' => 'FD 12M', 'account_type' => 'fixed_deposit', 'currency_code' => 'LKR', 'opening_balance' => '200000.00', 'opening_balance_date' => '2026-12-01',
    ])->assertCreated();

    // 4. Credit Card Debt: 25,000 LKR (subtracts from net position!)
    $this->withToken($token)->postJson('/api/v1/financial-accounts', [
        'name' => 'Visa', 'account_type' => 'credit_card', 'currency_code' => 'LKR', 'opening_balance' => '25000.00', 'opening_balance_date' => '2026-12-01',
    ])->assertCreated();

    // 5. EUR account with NO FX rate (opening 0 so creation succeeds, then triggers warning)
    $this->withToken($token)->postJson('/api/v1/financial-accounts', [
        'name' => 'EUR Unrated', 'account_type' => 'foreign_currency', 'currency_code' => 'EUR', 'opening_balance' => '0.00', 'opening_balance_date' => '2026-12-01',
    ])->assertCreated();

    $summary = $this->withToken($token)->getJson('/api/v1/financial-accounts/summary');
    $summary->assertOk()
        ->assertJsonPath('data.base_currency_code', 'LKR')
        ->assertJsonPath('data.total_liquid_cash_base', '130000.0000')
        ->assertJsonPath('data.total_fixed_deposits_base', '200000.0000')
        ->assertJsonPath('data.total_credit_card_debt_base', '25000.0000')
        ->assertJsonPath('data.net_account_position_base', '305000.0000')
        ->assertJsonPath('data.budgetable_liquid_pool_base', '130000.0000');

    expect($summary->json('data.fx_warnings'))->toHaveCount(1)
        ->and($summary->json('data.fx_warnings.0.currency_code'))->toBe('EUR');
});
