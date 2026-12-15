<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Identity\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('compares baseline against saved scenarios and computes exact ending deltas', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    FinancialAccount::factory()->create([
        'user_id' => $user->id,
        'account_type' => AccountType::BANK,
        'currency_code' => 'USD',
        'current_balance' => '5000.0000',
    ]);

    $inFiveDays = CarbonImmutable::today()->addDays(5)->format('Y-m-d');
    $sRes = $this->actingAs($user)
        ->postJson('/api/v1/planning/scenarios', [
            'name' => 'Bonus Inflow',
            'horizon_days' => 30,
            'adjustments' => [
                [
                    'title' => 'Year-End Bonus',
                    'direction' => 'inflow',
                    'amount' => '1500.00',
                    'frequency' => 'once',
                    'effective_date' => $inFiveDays,
                ],
            ],
        ])
        ->assertCreated();

    $scenId = (int) $sRes->json('data.id');

    $this->actingAs($user)
        ->postJson('/api/v1/planning/scenarios/compare', [
            'scenario_ids' => [$scenId],
            'horizon_days' => 30,
        ])
        ->assertOk()
        ->assertJsonPath('data.baseline.ending_projected_balance_base', '5000.0000')
        ->assertJsonPath('data.scenarios.0.ending_projected_balance_base', '6500.0000')
        ->assertJsonPath('data.scenarios.0.ending_delta_vs_baseline_base', '1500.0000');
});
