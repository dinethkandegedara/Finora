<?php

declare(strict_types=1);

use App\Domains\Identity\Models\FinancialProfile;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserSetting;
use App\Domains\Identity\Services\UserProvisioningService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('atomically provisions User, UserProfile, FinancialProfile, UserSetting and OnboardingProgress', function (): void {
    $service = app(UserProvisioningService::class);

    $user = $service->provision([
        'name' => 'Dineth Kandegedara',
        'email' => 'Dineth@Example.com',
        'password' => 'StrongPass#2026!',
        'country_code' => 'LK',
    ]);

    expect($user->email)->toBe('dineth@example.com')
        ->and($user->public_id)->not->toBeEmpty()
        ->and($user->profile?->country_code)->toBe('LK')
        ->and($user->financialProfile?->base_currency_code)->toBe('LKR')
        ->and($user->financialProfile?->financial_year_start_month)->toBe(4)
        ->and($user->financialProfile?->financial_year_start_day)->toBe(1)
        ->and($user->financialProfile?->experience_mode)->toBe('essential')
        ->and($user->settings?->ai_insights_enabled)->toBeFalse()
        ->and($user->settings?->timezone)->toBe('Asia/Colombo')
        ->and($user->onboardingProgress?->is_completed)->toBeFalse()
        ->and($user->onboardingProgress?->current_step)->toBe('welcome_profile')
        ->and($user->toArray())->not->toHaveKeys(['password', 'remember_token']);
});

it('rolls back User creation atomically when a sub-profile constraint fails', function (): void {
    $service = app(UserProvisioningService::class);

    expect(fn () => $service->provision([
        'name' => 'Broken User',
        'email' => 'broken@example.com',
        'password' => 'StrongPass#2026!',
        'base_currency_code' => 'ZZZ', // invalid FK -> currencies.code
    ]))->toThrow(QueryException::class);

    expect(User::query()->where('email', 'broken@example.com')->exists())->toBeFalse();
});

it('enforces BelongsToUser tenant isolation so User B cannot query User A records', function (): void {
    $service = app(UserProvisioningService::class);

    $userA = $service->provision([
        'name' => 'User A',
        'email' => 'user-a@example.com',
        'password' => 'StrongPass#2026!',
        'base_currency_code' => 'USD',
    ]);

    $userB = $service->provision([
        'name' => 'User B',
        'email' => 'user-b@example.com',
        'password' => 'StrongPass#2026!',
        'base_currency_code' => 'LKR',
    ]);

    $this->actingAs($userB);

    $visibleProfiles = FinancialProfile::query()->get();
    expect($visibleProfiles)->toHaveCount(1)
        ->and($visibleProfiles->first()?->user_id)->toBe($userB->id)
        ->and(FinancialProfile::query()->where('user_id', $userA->id)->first())->toBeNull()
        ->and(UserSetting::query()->find($userA->settings?->id))->toBeNull();

    // Explicit system escape hatch works when explicitly invoked
    expect(FinancialProfile::query()->withoutTenantScope()->count())->toBe(2);
});
