<?php

declare(strict_types=1);

use App\Domains\Identity\Models\UserSession;
use App\Domains\Identity\Services\UserProvisioningService;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('lists active sessions with is_current flag and revokes a single session', function (): void {
    app(UserProvisioningService::class)->provision([
        'name' => 'Session User',
        'email' => 'sessions@example.com',
        'password' => 'StrongPass#2026!',
    ]);

    $login1 = $this->postJson('/api/v1/auth/login', [
        'email' => 'sessions@example.com',
        'password' => 'StrongPass#2026!',
        'device_name' => 'MacBook Pro',
    ])->assertOk();

    $login2 = $this->postJson('/api/v1/auth/login', [
        'email' => 'sessions@example.com',
        'password' => 'StrongPass#2026!',
        'device_name' => 'iPhone 16',
    ])->assertOk();

    /** @var string $token1 */
    $token1 = $login1->json('data.token');
    /** @var string $token2 */
    $token2 = $login2->json('data.token');

    $listRes = $this->withToken($token1)->getJson('/api/v1/auth/sessions');
    $listRes->assertOk()->assertJsonPath('meta.count', 2);

    /** @var list<array{id: int, device_label: string, is_current: bool}> $sessions */
    $sessions = $listRes->json('data');
    $otherSession = collect($sessions)->firstWhere('is_current', false);
    expect($otherSession)->not->toBeNull();

    $this->withToken($token1)
        ->deleteJson('/api/v1/auth/sessions/'.$otherSession['id'])
        ->assertOk();

    // Verify revoked session record marked and second token invalidated
    expect(UserSession::query()->withoutTenantScope()->find($otherSession['id'])?->revoked_at)->not->toBeNull();
    $this->withToken($token1)->getJson('/api/v1/auth/sessions')->assertJsonPath('meta.count', 1);

    // Ensure token2 is no longer valid
    $this->app->make('auth')->forgetGuards();
    $this->withToken($token2)->getJson('/api/v1/auth/me')->assertStatus(401);
});

it('revokes all other sessions only when current_password matches', function (): void {
    app(UserProvisioningService::class)->provision([
        'name' => 'Multi Device',
        'email' => 'multi@example.com',
        'password' => 'StrongPass#2026!',
    ]);

    $t1 = (string) $this->postJson('/api/v1/auth/login', [
        'email' => 'multi@example.com',
        'password' => 'StrongPass#2026!',
        'device_name' => 'Device 1',
    ])->json('data.token');

    $this->postJson('/api/v1/auth/login', [
        'email' => 'multi@example.com',
        'password' => 'StrongPass#2026!',
        'device_name' => 'Device 2',
    ])->assertOk();

    $this->postJson('/api/v1/auth/login', [
        'email' => 'multi@example.com',
        'password' => 'StrongPass#2026!',
        'device_name' => 'Device 3',
    ])->assertOk();

    // Wrong password -> 422
    $this->withToken($t1)
        ->deleteJson('/api/v1/auth/sessions/others', ['current_password' => 'WrongPass#1'])
        ->assertStatus(422);

    // Right password -> revokes 2 other sessions, keeps current
    $this->withToken($t1)
        ->deleteJson('/api/v1/auth/sessions/others', ['current_password' => 'StrongPass#2026!'])
        ->assertOk()
        ->assertJsonPath('data.revoked_count', 2);

    $this->withToken($t1)
        ->getJson('/api/v1/auth/sessions')
        ->assertOk()
        ->assertJsonPath('meta.count', 1);
});

it('denies cross-tenant session revocation between User A and User B', function (): void {
    app(UserProvisioningService::class)->provision([
        'name' => 'User A',
        'email' => 'sess-a@example.com',
        'password' => 'StrongPass#2026!',
    ]);
    app(UserProvisioningService::class)->provision([
        'name' => 'User B',
        'email' => 'sess-b@example.com',
        'password' => 'StrongPass#2026!',
    ]);

    $tokenA = (string) $this->postJson('/api/v1/auth/login', [
        'email' => 'sess-a@example.com',
        'password' => 'StrongPass#2026!',
        'device_name' => 'User A Laptop',
    ])->json('data.token');

    $tokenB = (string) $this->postJson('/api/v1/auth/login', [
        'email' => 'sess-b@example.com',
        'password' => 'StrongPass#2026!',
        'device_name' => 'User B Phone',
    ])->json('data.token');

    $sessionAId = (int) $this->withToken($tokenA)
        ->getJson('/api/v1/auth/sessions')
        ->json('data.0.id');

    $this->app->make('auth')->forgetGuards();

    // User B attempts to revoke User A's session -> 404
    $this->withToken($tokenB)
        ->deleteJson('/api/v1/auth/sessions/'.$sessionAId)
        ->assertStatus(404);

    expect(UserSession::query()->withoutTenantScope()->find($sessionAId)?->revoked_at)->toBeNull();
});
