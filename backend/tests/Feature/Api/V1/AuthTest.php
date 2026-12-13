<?php

declare(strict_types=1);

use App\Domains\Identity\Events\UserRegistered;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\UserProvisioningService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('registers a user, provisions profiles, fires UserRegistered and rejects weak or duplicate inputs', function (): void {
    Event::fake([UserRegistered::class]);

    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Amaya Perera',
        'email' => 'Amaya@Example.com',
        'password' => 'Finora#2026!',
        'password_confirmation' => 'Finora#2026!',
        'country_code' => 'LK',
    ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.user.email', 'amaya@example.com')
        ->assertJsonPath('data.user.financial_profile.base_currency_code', 'LKR')
        ->assertJsonPath('data.user.onboarding_progress.is_completed', false);

    Event::assertDispatched(UserRegistered::class);

    // Duplicate email -> 422
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Duplicate',
        'email' => 'amaya@example.com',
        'password' => 'Finora#2026!',
        'password_confirmation' => 'Finora#2026!',
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED');

    // Weak password -> 422
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Weak Pass',
        'email' => 'weak@example.com',
        'password' => 'simple123',
        'password_confirmation' => 'simple123',
    ])->assertStatus(422);
});

it('logs in via Sanctum token, returns /auth/me, and revokes token on logout', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Kasun Silva',
        'email' => 'kasun@example.com',
        'password' => 'Finora#2026!',
    ]);

    $loginRes = $this->postJson('/api/v1/auth/login', [
        'email' => 'KASUN@EXAMPLE.COM',
        'password' => 'Finora#2026!',
        'device_name' => 'Pixel 9',
    ]);

    $loginRes->assertOk()
        ->assertJsonPath('data.user.email', 'kasun@example.com')
        ->assertJsonStructure(['data' => ['user', 'token']]);

    /** @var string $token */
    $token = $loginRes->json('data.token');

    $this->withToken($token)
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.user.email', $user->email);

    $this->withToken($token)
        ->postJson('/api/v1/auth/logout')
        ->assertOk();

    expect($user->tokens()->count())->toBe(0);
});

it('returns identical 401 INVALID_CREDENTIALS for wrong password and unknown email, and enforces 429 brute-force lockout', function (): void {
    app(UserProvisioningService::class)->provision([
        'name' => 'Lockout Target',
        'email' => 'target@example.com',
        'password' => 'Finora#2026!',
    ]);

    $unknown = $this->postJson('/api/v1/auth/login', [
        'email' => 'nobody@example.com',
        'password' => 'WrongPass#123',
    ]);
    $unknown->assertStatus(401)
        ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'target@example.com',
            'password' => 'WrongPass#123',
        ])->assertStatus(401)
            ->assertJsonPath('error.code', 'INVALID_CREDENTIALS')
            ->assertJsonPath('error.message', $unknown->json('error.message'));
    }

    // 6th attempt -> 429 with Retry-After header
    $locked = $this->postJson('/api/v1/auth/login', [
        'email' => 'target@example.com',
        'password' => 'Finora#2026!',
    ]);
    $locked->assertStatus(429)
        ->assertJsonPath('error.code', 'RATE_LIMIT_EXCEEDED');
    expect($locked->headers->get('Retry-After'))->not->toBeNull();
});

it('rejects deactivated accounts at login with 403 and unauthenticated /auth/me with 401', function (): void {
    $user = app(UserProvisioningService::class)->provision([
        'name' => 'Inactive User',
        'email' => 'inactive@example.com',
        'password' => 'Finora#2026!',
    ]);
    User::query()->whereKey($user->id)->update(['status' => 'deactivated']);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'inactive@example.com',
        'password' => 'Finora#2026!',
    ])->assertStatus(403)
        ->assertJsonPath('error.code', 'ACCOUNT_DEACTIVATED');

    $this->getJson('/api/v1/auth/me')->assertStatus(401);
});
