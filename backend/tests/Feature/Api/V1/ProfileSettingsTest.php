<?php

declare(strict_types=1);

use App\Domains\Identity\Services\UserProvisioningService;
use App\Shared\Models\AuditLog;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('updates personal profile, financial profile and settings while emitting audit logs', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Dineth K',
        'email' => 'settings@example.com',
        'password' => 'StrongPass#2026!',
        'base_currency_code' => 'USD',
    ]);

    $token = $user->createToken('Browser')->plainTextToken;

    $this->withToken($token)->patchJson('/api/v1/profile', [
        'name' => 'Dineth Kandegedara',
        'display_name' => 'Dineth',
        'country_code' => 'LK',
        'bio' => 'Personal finance architect',
    ])->assertOk()
        ->assertJsonPath('data.user.name', 'Dineth Kandegedara')
        ->assertJsonPath('data.user.profile.country_code', 'LK');

    $this->withToken($token)->patchJson('/api/v1/financial-profile', [
        'base_currency_code' => 'LKR',
        'financial_year_start_month' => 4,
        'financial_year_start_day' => 1,
        'experience_mode' => 'advanced',
    ])->assertOk()
        ->assertJsonPath('data.base_currency_code', 'LKR')
        ->assertJsonPath('data.experience_mode', 'advanced');

    $this->withToken($token)->patchJson('/api/v1/settings', [
        'timezone' => 'Asia/Colombo',
        'theme_preference' => 'theme-light',
        'privacy_blur_default' => true,
        'ai_insights_enabled' => true,
    ])->assertOk()
        ->assertJsonPath('data.timezone', 'Asia/Colombo')
        ->assertJsonPath('data.theme_preference', 'theme-light')
        ->assertJsonPath('data.ai_insights_enabled', true);

    $events = AuditLog::query()->where('user_id', $user->id)->pluck('event_type')->all();
    expect($events)->toContain(
        'financial_profile.base_currency_changed',
        'financial_profile.financial_year_changed',
        'settings.ai_insights_toggled',
    );
});

it('rejects invalid currency, FY day 29, timezone, theme, and prohibited user_id with 422', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Validator User',
        'email' => 'val@example.com',
        'password' => 'StrongPass#2026!',
    ]);
    $token = $user->createToken('Browser')->plainTextToken;

    $this->withToken($token)->patchJson('/api/v1/financial-profile', [
        'base_currency_code' => 'XXX',
        'financial_year_start_day' => 29,
        'user_id' => 999,
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['base_currency_code', 'financial_year_start_day', 'user_id'], 'error.details');

    $this->withToken($token)->patchJson('/api/v1/settings', [
        'timezone' => 'Mars/Olympus',
        'theme_preference' => 'theme99',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['timezone', 'theme_preference'], 'error.details');
});
