<?php

declare(strict_types=1);

use App\Domains\Goals\Events\GoalMilestoneReached;
use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

it('creates custom milestones, dispatches GoalMilestoneReached, and adjusts goal target recalculating system milestones', function (): void {
    $this->seed(CurrencySeeder::class);
    Event::fake([GoalMilestoneReached::class]);

    $user = User::factory()->create();

    $createRes = $this->actingAs($user)
        ->postJson('/api/v1/goals', [
            'name' => 'House Deposit',
            'goal_type' => 'property',
            'currency_code' => 'USD',
            'target_amount' => '10000.00',
        ])
        ->assertCreated();
    $goalId = (int) $createRes->json('data.id');

    // Set current_amount = 10000 and completed
    $goal = FinancialGoal::findOrFail($goalId);
    $goal->current_amount = '10000.0000';
    $goal->save();

    // Add custom milestone at 5000 (immediately reached -> dispatches GoalMilestoneReached!)
    $mRes = $this->actingAs($user)
        ->postJson("/api/v1/goals/{$goalId}/milestones", [
            'title' => 'Booking Deposit Ready',
            'target_amount' => '5000.00',
        ])
        ->assertCreated()
        ->assertJsonPath('data.is_reached', true);

    Event::assertDispatched(GoalMilestoneReached::class);

    // Adjust target upward to 20000 -> reopens to active and recalculates 50% milestone to 10000
    $adjRes = $this->actingAs($user)
        ->postJson("/api/v1/goals/{$goalId}/adjust", [
            'target_amount' => '20000.00',
            'priority' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.target_amount', '20000.0000');

    $milestone50 = collect($adjRes->json('data.milestones'))
        ->first(static fn (array $m): bool => ($m['is_system_default'] ?? false) === true && ($m['target_percent'] ?? null) === '50.00');
    expect($milestone50['target_amount'])->toBe('10000.0000');

    // Delete custom milestone
    $customId = (int) $mRes->json('data.id');
    $this->actingAs($user)
        ->deleteJson("/api/v1/goals/{$goalId}/milestones/{$customId}")
        ->assertOk();
});
