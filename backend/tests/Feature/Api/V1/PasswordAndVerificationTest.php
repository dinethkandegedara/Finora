<?php

declare(strict_types=1);

use App\Domains\Identity\Notifications\ResetPasswordNotification;
use App\Domains\Identity\Notifications\VerifyEmailNotification;
use App\Domains\Identity\Services\UserProvisioningService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
    Notification::fake();
});

it('sends reset notification without leaking whether email exists', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Nimal Fernando',
        'email' => 'nimal@example.com',
        'password' => 'OldPass#2026!',
    ]);

    $existing = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nimal@example.com']);
    $missing = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ghost@example.com']);

    $existing->assertOk();
    $missing->assertOk();
    expect($existing->json('data.message'))->toBe($missing->json('data.message'));

    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

it('resets password with valid token, revokes existing Sanctum tokens, and rejects invalid token', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Reset User',
        'email' => 'reset@example.com',
        'password' => 'OldPass#2026!',
    ]);
    $user->createToken('Laptop');
    expect($user->tokens()->count())->toBe(1);

    // Invalid token -> 422
    $this->postJson('/api/v1/auth/reset-password', [
        'token' => 'bogus-token',
        'email' => 'reset@example.com',
        'password' => 'NewPass#2026!',
        'password_confirmation' => 'NewPass#2026!',
    ])->assertStatus(422);

    $token = Password::broker()->createToken($user);

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => $token,
        'email' => 'reset@example.com',
        'password' => 'NewPass#2026!',
        'password_confirmation' => 'NewPass#2026!',
    ])->assertOk();

    $user->refresh();
    expect(Hash::check('NewPass#2026!', $user->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0);
});

it('updates password for authenticated user and rejects reusing current password', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Change Pass',
        'email' => 'change@example.com',
        'password' => 'CurrentPass#2026!',
    ]);

    $token1 = $user->createToken('Device 1')->plainTextToken;
    $user->createToken('Device 2');

    // Reusing same password -> 422
    $this->withToken($token1)->putJson('/api/v1/auth/password', [
        'current_password' => 'CurrentPass#2026!',
        'password' => 'CurrentPass#2026!',
        'password_confirmation' => 'CurrentPass#2026!',
    ])->assertStatus(422);

    // Valid password change revoking other tokens
    $this->withToken($token1)->putJson('/api/v1/auth/password', [
        'current_password' => 'CurrentPass#2026!',
        'password' => 'UpdatedPass#2026!',
        'password_confirmation' => 'UpdatedPass#2026!',
        'revoke_other_sessions' => true,
    ])->assertOk();

    $user->refresh();
    expect(Hash::check('UpdatedPass#2026!', $user->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(1);
});

it('sends verification notification and verifies signed email link', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Verify User',
        'email' => 'verify@example.com',
        'password' => 'StrongPass#2026!',
    ]);

    $token = $user->createToken('Browser')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/auth/email/verification-notification')
        ->assertOk();

    Notification::assertSentTo($user, VerifyEmailNotification::class);

    $signedUrl = URL::temporarySignedRoute(
        'api.v1.auth.verification.verify',
        now()->addMinutes(30),
        [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ],
    );

    $this->getJson($signedUrl)
        ->assertOk()
        ->assertJsonPath('data.verified', true);

    expect($user->fresh()?->hasVerifiedEmail())->toBeTrue();
});
