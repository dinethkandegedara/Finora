<?php

declare(strict_types=1);

use App\Domains\Identity\Services\UserProvisioningService;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('progresses step-by-step through onboarding and completes idempotently', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'New User',
        'email' => 'onboard@example.com',
        'password' => 'StrongPass#2026!',
    ]);
    $token = $user->createToken('Browser')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/onboarding')
        ->assertOk()
        ->assertJsonPath('data.current_step', 'welcome_profile')
        ->assertJsonPath('data.is_completed', false);

    $this->withToken($token)->patchJson('/api/v1/onboarding/step', [
        'step' => 'welcome_profile',
        'country_code' => 'LK',
        'base_currency_code' => 'LKR',
        'timezone' => 'Asia/Colombo',
    ])->assertOk()
        ->assertJsonPath('data.current_step', 'financial_year');

    $this->withToken($token)->patchJson('/api/v1/onboarding/step', [
        'step' => 'financial_year',
        'financial_year_start_month' => 4,
        'financial_year_start_day' => 1,
        'experience_mode' => 'balanced',
    ])->assertOk()
        ->assertJsonPath('data.current_step', 'appearance');

    $this->withToken($token)->patchJson('/api/v1/onboarding/step', [
        'step' => 'appearance',
        'theme_preference' => 'theme7',
        'privacy_blur_default' => true,
    ])->assertOk()
        ->assertJsonPath('data.current_step', 'ready');

    $firstComplete = $this->withToken($token)->postJson('/api/v1/onboarding/complete')
        ->assertOk()
        ->assertJsonPath('data.is_completed', true);

    $completedAt = $firstComplete->json('data.completed_at');
    expect($completedAt)->not->toBeNull();

    // Idempotent second call does not reset completed_at
    $this->withToken($token)->postJson('/api/v1/onboarding/complete')
        ->assertOk()
        ->assertJsonPath('data.completed_at', $completedAt);
});

it('supports skipping onboarding and rejects invalid step names with 422', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Skip User',
        'email' => 'skip@example.com',
        'password' => 'StrongPass#2026!',
    ]);
    $token = $user->createToken('Browser')->plainTextToken;

    $this->withToken($token)->patchJson('/api/v1/onboarding/step', [
        'step' => 'non_existent_step',
    ])->assertStatus(422);

    $this->withToken($token)->postJson('/api/v1/onboarding/skip')
        ->assertOk()
        ->assertJsonPath('data.is_completed', true);
});
