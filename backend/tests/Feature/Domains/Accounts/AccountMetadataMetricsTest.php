<?php

declare(strict_types=1);

use App\Domains\Identity\Services\UserProvisioningService;
use App\Domains\Ledger\Models\ExchangeRate;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('computes Credit Card available credit & utilization, Fixed Deposit maturity, and FX base equivalent while stripping unknown metadata', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Metrics User',
        'email' => 'metrics@example.com',
        'password' => 'StrongPass#2026!',
        'base_currency_code' => 'LKR',
    ]);
    $token = $user->createToken('Browser')->plainTextToken;

    // 1. Credit Card: limit 200,000, balance 50,000 => available 150,000, utilization 25.00%
    $ccRes = $this->withToken($token)->postJson('/api/v1/financial-accounts', [
        'name' => 'Amex Gold',
        'account_type' => 'credit_card',
        'currency_code' => 'LKR',
        'opening_balance' => '50000.00',
        'opening_balance_date' => '2026-12-01',
        'metadata' => [
            'credit_limit' => '200000.00',
            'statement_day' => 15,
            'payment_due_day' => 28,
            'malicious_extra_key' => 'strip-me',
        ],
    ]);

    $ccRes->assertCreated()
        ->assertJsonPath('data.metrics.available_credit', '150000.0000')
        ->assertJsonPath('data.metrics.utilization_percent', '25.00');
    expect($ccRes->json('data.metadata'))->not->toHaveKey('malicious_extra_key');

    // 2. Fixed Deposit: 100,000 @ 10% for 365 days => estimated_maturity_value 110,000.0000
    $fdRes = $this->withToken($token)->postJson('/api/v1/financial-accounts', [
        'name' => '1-Year FD',
        'account_type' => 'fixed_deposit',
        'currency_code' => 'LKR',
        'opening_balance' => '100000.00',
        'opening_balance_date' => '2026-01-01',
        'metadata' => [
            'interest_rate' => '10.00',
            'start_date' => '2026-01-01',
            'maturity_date' => '2027-01-01',
            'auto_renew' => true,
        ],
    ]);
    $fdRes->assertCreated()
        ->assertJsonPath('data.metrics.estimated_maturity_value', '110000.0000');

    // 3. Foreign USD account with live FX rate
    ExchangeRate::query()->create([
        'user_id' => null, 'from_currency_code' => 'USD', 'to_currency_code' => 'LKR', 'rate' => '305.0000000000', 'rate_date' => '2026-12-01', 'source' => 'system_feed',
    ]);
    $fxRes = $this->withToken($token)->postJson('/api/v1/financial-accounts', [
        'name' => 'USD Reserve',
        'account_type' => 'foreign_currency',
        'currency_code' => 'USD',
        'opening_balance' => '200.00',
        'opening_balance_date' => '2026-12-01',
    ]);
    $fxRes->assertCreated()
        ->assertJsonPath('data.metrics.current_base_equivalent', '61000.0000')
        ->assertJsonPath('data.metrics.fx_rate_missing', false);

    // 4. Invalid FD maturity_date <= start_date -> 422
    $this->withToken($token)->postJson('/api/v1/financial-accounts', [
        'name' => 'Bad FD',
        'account_type' => 'fixed_deposit',
        'currency_code' => 'LKR',
        'metadata' => [
            'start_date' => '2026-12-10',
            'maturity_date' => '2026-12-01',
        ],
    ])->assertStatus(422);
});
