<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('supports virtual earmark, atomic transfer-contribution, auto-completion at 100% and withdrawal reopening', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    $checking = FinancialAccount::factory()->create([
        'user_id' => $user->id,
        'account_type' => AccountType::BANK,
        'currency_code' => 'USD',
        'current_balance' => '3000.0000',
    ]);
    $savings = FinancialAccount::factory()->create([
        'user_id' => $user->id,
        'account_type' => AccountType::SAVINGS,
        'currency_code' => 'USD',
        'current_balance' => '500.0000',
    ]);

    $createRes = $this->actingAs($user)
        ->postJson('/api/v1/goals', [
            'name' => 'Laptop Fund',
            'goal_type' => 'purchase',
            'currency_code' => 'USD',
            'target_amount' => '1000.00',
            'funding_account_ids' => [$savings->id],
        ])
        ->assertCreated();
    $goalId = (int) $createRes->json('data.id');

    // 1. Virtual earmark 400.00 from savings (zero bank balance change)
    $this->actingAs($user)
        ->withHeader('Idempotency-Key', 'goal-earmark-1')
        ->postJson("/api/v1/goals/{$goalId}/contributions", [
            'contribution_type' => 'earmark',
            'financial_account_id' => $savings->id,
            'amount' => '400.00',
        ])
        ->assertCreated();

    expect($savings->fresh()?->current_balance)->toBe('500.0000');

    // Over-earmark (200 > 100 remaining) -> 422
    $this->actingAs($user)
        ->withHeader('Idempotency-Key', 'goal-earmark-over')
        ->postJson("/api/v1/goals/{$goalId}/contributions", [
            'contribution_type' => 'earmark',
            'financial_account_id' => $savings->id,
            'amount' => '200.00',
        ])
        ->assertStatus(422);

    // 2. Atomic transfer_contribution 600.00 (checking -> savings + earmark -> hits 1000.00 = completed!)
    $this->actingAs($user)
        ->withHeader('Idempotency-Key', 'goal-transfer-1')
        ->postJson("/api/v1/goals/{$goalId}/contributions", [
            'contribution_type' => 'transfer_contribution',
            'source_account_id' => $checking->id,
            'destination_account_id' => $savings->id,
            'amount' => '600.00',
        ])
        ->assertCreated();

    expect($checking->fresh()?->current_balance)->toBe('-600.0000');
    expect($savings->fresh()?->current_balance)->toBe('600.0000');
    expect(FinancialGoal::find($goalId)?->status->value)->toBe('completed');

    // 3. Withdraw 200.00 -> reopens to active (800.00)
    $this->actingAs($user)
        ->withHeader('Idempotency-Key', 'goal-withdraw-1')
        ->postJson("/api/v1/goals/{$goalId}/withdraw", [
            'financial_account_id' => $savings->id,
            'amount' => '200.00',
        ])
        ->assertCreated();

    $goal = FinancialGoal::find($goalId);
    expect($goal?->current_amount)->toBe('800.0000');
    expect($goal?->status->value)->toBe('active');
});
