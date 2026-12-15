<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('evaluates cash and financed purchase affordability against liquidity and safety floor', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    FinancialAccount::factory()->create([
        'user_id' => $user->id,
        'account_type' => AccountType::BANK,
        'currency_code' => 'USD',
        'current_balance' => '2000.0000',
    ]);

    // Set safety floor to 1000
    $this->actingAs($user)
        ->putJson('/api/v1/planning/safety-rules', ['min_liquid_balance_base' => '1000.00'])
        ->assertOk();

    // 500 cash -> affordable (post lowest = 1500 >= 1000)
    $this->actingAs($user)
        ->postJson('/api/v1/planning/affordability', [
            'item_name' => 'Monitor',
            'purchase_price' => '500.00',
            'payment_mode' => 'cash',
        ])
        ->assertOk()
        ->assertJsonPath('data.verdict', 'affordable');

    // 1500 cash -> tight_margin (post lowest = 500 < 1000)
    $this->actingAs($user)
        ->postJson('/api/v1/planning/affordability', [
            'item_name' => 'Laptop',
            'purchase_price' => '1500.00',
            'payment_mode' => 'cash',
        ])
        ->assertOk()
        ->assertJsonPath('data.verdict', 'tight_margin')
        ->assertJsonPath('data.breaches_safety_floor', true);

    // 2500 cash -> not_affordable (post lowest = -500)
    $this->actingAs($user)
        ->postJson('/api/v1/planning/affordability', [
            'item_name' => 'Motorbike',
            'purchase_price' => '2500.00',
            'payment_mode' => 'cash',
        ])
        ->assertOk()
        ->assertJsonPath('data.verdict', 'not_affordable')
        ->assertJsonPath('data.causes_negative_balance', true);
});
