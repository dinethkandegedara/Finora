<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Enums\LiabilityStatus;
use App\Domains\Liabilities\Models\Liability;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('compares Avalanche vs Snowball payoff strategies without mutating liabilities', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();

    // Small balance low rate vs larger balance high rate
    $smallLow = Liability::factory()->create([
        'user_id' => $user->id,
        'name' => 'Small Low-Rate Loan',
        'currency_code' => 'USD',
        'principal_original' => '1000.0000',
        'principal_outstanding' => '1000.0000',
        'interest_rate' => '6.0000',
        'status' => LiabilityStatus::ACTIVE,
    ]);

    $bigHigh = Liability::factory()->create([
        'user_id' => $user->id,
        'name' => 'High-APR Credit Card',
        'currency_code' => 'USD',
        'principal_original' => '3000.0000',
        'principal_outstanding' => '3000.0000',
        'interest_rate' => '24.0000',
        'status' => LiabilityStatus::ACTIVE,
    ]);

    $res = $this->actingAs($user)
        ->postJson('/api/v1/planning/debt-payoff', ['extra_monthly_payment' => '300.00'])
        ->assertOk()
        ->assertJsonPath('data.active_debt_count', 2);

    // Avalanche must save interest vs Snowball
    expect((float) $res->json('data.interest_saved_by_avalanche'))->toBeGreaterThan(0);

    // Liabilities remain completely untouched
    expect($smallLow->fresh()?->principal_outstanding)->toBe('1000.0000');
    expect($bigHigh->fresh()?->principal_outstanding)->toBe('3000.0000');
});
