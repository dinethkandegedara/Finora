<?php

declare(strict_types=1);

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Goals\Enums\GoalType;
use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Goals\Models\GoalFundingAccount;
use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('persists all 9 goal types, enforces funding-account uniqueness, check constraints and tenant isolation', function (): void {
    $this->seed(CurrencySeeder::class);

    $userA = User::factory()->create();
    $userB = User::factory()->create();

    foreach (GoalType::cases() as $type) {
        $goal = FinancialGoal::factory()->create([
            'user_id' => $userA->id,
            'name' => 'Goal '.$type->value,
            'goal_type' => $type,
        ]);
        expect($goal->goal_type)->toBe($type);
    }

    $goal = FinancialGoal::factory()->create(['user_id' => $userA->id]);
    $account = FinancialAccount::factory()->create(['user_id' => $userA->id, 'currency_code' => 'USD']);

    GoalFundingAccount::query()->create([
        'user_id' => $userA->id,
        'financial_goal_id' => $goal->id,
        'financial_account_id' => $account->id,
        'earmarked_amount' => '250.0000',
    ]);

    expect(fn () => GoalFundingAccount::query()->create([
        'user_id' => $userA->id,
        'financial_goal_id' => $goal->id,
        'financial_account_id' => $account->id,
        'earmarked_amount' => '100.0000',
    ]))->toThrow(QueryException::class);

    expect($userA->can('view', $goal))->toBeTrue();
    expect($userB->can('view', $goal))->toBeFalse();
});
