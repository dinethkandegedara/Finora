<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('updates financial safety rules and detects liquidity floor breaches', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    FinancialAccount::factory()->create([
        'user_id' => $user->id,
        'account_type' => AccountType::BANK,
        'currency_code' => 'USD',
        'current_balance' => '1500.0000',
    ]);

    // Set minimum liquid balance floor to 2000 -> breached by 500
    $this->actingAs($user)
        ->putJson('/api/v1/planning/safety-rules', [
            'min_liquid_balance_base' => '2000.00',
            'warning_buffer_days' => 14,
            'max_debt_to_income_percent' => '35.00',
            'min_emergency_months' => 6,
        ])
        ->assertOk()
        ->assertJsonPath('data.is_breached', true)
        ->assertJsonPath('data.breach_amount_base', '500.0000')
        ->assertJsonPath('data.safety_status', 'breached');
});
