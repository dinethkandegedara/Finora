<?php

declare(strict_types=1);

use App\Shared\Http\Controllers\HealthController;

test('GET /api/v1/health returns 200 readiness checks without exposing sensitive internals', function (): void {
    $response = $this->getJson('/api/v1/health');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', 'ok')
        ->assertJsonPath('data.checks.database', 'up')
        ->assertJsonPath('data.checks.storage', 'up')
        ->assertJsonPath('data.version', HealthController::APP_VERSION)
        ->assertJsonPath('data.timezone', 'UTC');

    $body = strtolower((string) $response->getContent());
    expect($body)
        ->not->toContain('127.0.0.1')
        ->not->toContain('finora_testing')
        ->not->toContain('php_version')
        ->not->toContain('xampp')
        ->not->toContain('password');
});

test('private disk is configured outside public webroot and never symlinked', function (): void {
    $privateRoot = (string) config('filesystems.disks.private.root');
    $links = (array) config('filesystems.links');

    expect($privateRoot)->toContain('private')
        ->and(config('filesystems.disks.private.visibility'))->toBe('private')
        ->and(config('filesystems.disks.private.serve'))->toBeFalse()
        ->and(in_array($privateRoot, $links, true))->toBeFalse();
});
