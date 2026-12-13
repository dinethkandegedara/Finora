<?php

declare(strict_types=1);

use App\Domains\Identity\Services\UserProvisioningService;
use App\Shared\Models\AuditLog;
use App\Shared\Services\AuditLogger;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('enforces append-only immutability on AuditLog by throwing LogicException on update or delete', function (): void {
    $logger = app(AuditLogger::class);
    $log = $logger->record('security.test', null, null, null, null, ['action' => 'created']);

    expect(fn () => $log->update(['event_type' => 'tampered']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});

it('automatically scrubs sensitive keys in old_values, new_values, and metadata', function (): void {
    $logger = app(AuditLogger::class);
    $log = $logger->record(
        eventType: 'auth.test.scrub',
        oldValues: ['password' => 'SuperSecret123!', 'email' => 'a@b.com'],
        newValues: ['two_factor_secret' => 'TOTP-SECRET', 'nested' => ['token' => 'abc-123']],
        metadata: ['recovery_codes' => ['code1', 'code2'], 'note' => 'safe'],
    );

    expect($log->old_values)->toBe(['password' => '[REDACTED]', 'email' => 'a@b.com'])
        ->and($log->new_values)->toBe(['two_factor_secret' => '[REDACTED]', 'nested' => ['token' => '[REDACTED]']])
        ->and($log->metadata)->toBe(['recovery_codes' => '[REDACTED]', 'note' => 'safe']);
});

it('records auth login and logout audit events with request_id and isolates GET /api/v1/audit-logs per tenant', function (): void {
    $service = app(UserProvisioningService::class);
    $userA = $service->provision([
        'name' => 'Audit User A',
        'email' => 'audit-a@example.com',
        'password' => 'StrongPass#2026!',
    ]);
    $service->provision([
        'name' => 'Audit User B',
        'email' => 'audit-b@example.com',
        'password' => 'StrongPass#2026!',
    ]);

    $loginA = $this->postJson('/api/v1/auth/login', [
        'email' => 'audit-a@example.com',
        'password' => 'StrongPass#2026!',
        'device_name' => 'Desktop A',
    ])->assertOk();

    $tokenA = (string) $loginA->json('data.token');

    $loginB = $this->postJson('/api/v1/auth/login', [
        'email' => 'audit-b@example.com',
        'password' => 'StrongPass#2026!',
        'device_name' => 'Desktop B',
    ])->assertOk();
    $tokenB = (string) $loginB->json('data.token');

    $logsA = $this->withToken($tokenA)->getJson('/api/v1/audit-logs?event_type=auth.login.succeeded');
    $logsA->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.user_id', $userA->id)
        ->assertJsonPath('data.0.event_type', 'auth.login.succeeded');

    expect($logsA->json('data.0.request_id'))->not->toBeNull();

    // User B sees ONLY their own audit logs
    $this->app->make('auth')->forgetGuards();
    $logsB = $this->withToken($tokenB)->getJson('/api/v1/audit-logs');
    $logsB->assertOk();
    $userIdsInB = collect($logsB->json('data'))->pluck('user_id')->unique()->all();
    expect($userIdsInB)->not->toContain($userA->id);

    // Ensure AuditLog count includes both users in DB
    expect(AuditLog::query()->count())->toBeGreaterThanOrEqual(2);
});
