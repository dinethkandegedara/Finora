<?php

declare(strict_types=1);

use App\Domains\Identity\Models\User;
use Laravel\Sanctum\Sanctum;

it('auto-provisions default education state on GET /api/v1/education/state', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/education/state')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.onboarding_checklist.dismissed', false)
        ->assertJsonPath('data.onboarding_checklist.steps.first_account', false)
        ->assertJsonPath('data.completed_tours.completed', [])
        ->assertJsonPath('data.completed_tours.skipped', [])
        ->assertJsonPath('data.dismissed_tips', [])
        ->assertJsonPath('data.help_preferences.show_info_tips', true);
});

it('merges partial checklist steps, completed/skipped tours, dismissed tips, and resets cleanly', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->patchJson('/api/v1/education/state', [
        'onboarding_checklist' => [
            'steps' => [
                'first_account' => true,
                'monthly_budget' => true,
            ],
        ],
        'complete_tour' => 'dashboard',
        'skip_tour' => 'budgets',
        'dismiss_tip' => 'net_worth',
        'help_preferences' => [
            'show_info_tips' => false,
        ],
    ])
        ->assertOk()
        ->assertJsonPath('data.onboarding_checklist.steps.first_account', true)
        ->assertJsonPath('data.onboarding_checklist.steps.monthly_budget', true)
        ->assertJsonPath('data.onboarding_checklist.steps.income_source', false)
        ->assertJsonPath('data.completed_tours.completed', ['dashboard'])
        ->assertJsonPath('data.completed_tours.skipped', ['budgets'])
        ->assertJsonPath('data.dismissed_tips', ['net_worth'])
        ->assertJsonPath('data.help_preferences.show_info_tips', false);

    // Reset clears tours, dismissed tips, and checklist dismissed flag while preserving help preferences
    $this->postJson('/api/v1/education/reset')
        ->assertOk()
        ->assertJsonPath('data.completed_tours.completed', [])
        ->assertJsonPath('data.completed_tours.skipped', [])
        ->assertJsonPath('data.dismissed_tips', [])
        ->assertJsonPath('data.onboarding_checklist.dismissed', false)
        ->assertJsonPath('data.help_preferences.show_info_tips', false);
});

it('rejects unknown tour IDs and isolates education state strictly per tenant', function (): void {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    Sanctum::actingAs($userA);
    $this->patchJson('/api/v1/education/state', [
        'complete_tour' => 'unknown_tour_xyz',
    ])->assertStatus(422);

    $this->patchJson('/api/v1/education/state', [
        'complete_tour' => 'reports',
    ])->assertOk();

    Sanctum::actingAs($userB);
    $this->getJson('/api/v1/education/state')
        ->assertOk()
        ->assertJsonPath('data.completed_tours.completed', []);
});
