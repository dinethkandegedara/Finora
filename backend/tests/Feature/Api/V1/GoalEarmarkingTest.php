<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Goals\Models\GoalFundingAccount;
use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates goals with default milestones, rejects credit cards, coordinates unallocated funds and releases funds on cancel', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    $savings = FinancialAccount::factory()->create([
        'user_id' => $user->id,
        'account_type' => AccountType::SAVINGS,
        'currency_code' => 'USD',
        'current_balance' => '2000.0000',
        'include_in_budget_pool' => true,
    ]);
    $cc = FinancialAccount::factory()->create([
        'user_id' => $user->id,
        'account_type' => AccountType::CREDIT_CARD,
        'currency_code' => 'USD',
        'current_balance' => '0.0000',
    ]);

    // Reject credit card funding
    $this->actingAs($user)
        ->postJson('/api/v1/goals', [
            'name' => 'Bad Goal',
            'goal_type' => 'purchase',
            'currency_code' => 'USD',
            'target_amount' => '1000.00',
            'funding_account_ids' => [$cc->id],
        ])
        ->assertStatus(422);

    // Create valid goal with 4 default milestones
    $res = $this->actingAs($user)
        ->postJson('/api/v1/goals', [
            'name' => 'Emergency Fund',
            'goal_type' => 'emergency_fund',
            'currency_code' => 'USD',
            'target_amount' => '5000.00',
            'funding_account_ids' => [$savings->id],
        ])
        ->assertCreated();

    $goalId = (int) $res->json('data.id');
    expect($res->json('data.milestones'))->toHaveCount(4);

    // Earmark 1500.00 on savings account
    GoalFundingAccount::query()
        ->where('financial_goal_id', $goalId)
        ->where('financial_account_id', $savings->id)
        ->update(['earmarked_amount' => '1500.0000']);

    // Check earmark availability (2000 - 1500 = 500)
    $this->actingAs($user)
        ->getJson("/api/v1/financial-accounts/{$savings->id}/earmark-availability")
        ->assertOk()
        ->assertJsonPath('data.available_for_earmark', '500.0000');

    // Check Module 07 Unallocated Funds reflects 1500.00 earmarked
    $this->actingAs($user)
        ->getJson('/api/v1/budgets/unallocated-funds')
        ->assertOk()
        ->assertJsonPath('data.total_earmarked_goals_base', '1500.0000')
        ->assertJsonPath('data.unallocated_funds_base', '500.0000');

    // Cancel goal releases funds back to 2000.0000
    $this->actingAs($user)
        ->deleteJson("/api/v1/goals/{$goalId}")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    $this->actingAs($user)
        ->getJson("/api/v1/financial-accounts/{$savings->id}/earmark-availability")
        ->assertOk()
        ->assertJsonPath('data.available_for_earmark', '2000.0000');
});
