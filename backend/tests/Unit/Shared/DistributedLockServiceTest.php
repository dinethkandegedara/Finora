<?php

declare(strict_types=1);

use App\Shared\Services\DistributedLockService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Tests\TestCase;

uses(TestCase::class);

test('DistributedLockService namespaces ledger keys deterministically and executes callback', function (): void {
    $service = new DistributedLockService;

    expect($service->fullKey($service->ledgerKeyForUser(42)))
        ->toBe('finora:lock:ledger:u:42');

    $result = $service->run('ledger:u:42', static fn (): string => 'posted-ok', ttlSeconds: 5, waitSeconds: 1);

    expect($result)->toBe('posted-ok');
});

test('DistributedLockService prevents concurrent acquisition when lock is held', function (): void {
    $service = new DistributedLockService;
    $heldLock = $service->acquire('ledger:u:99', ttlSeconds: 10);

    expect($heldLock->get())->toBeTrue();

    try {
        expect(fn () => $service->run('ledger:u:99', static fn (): string => 'never', ttlSeconds: 10, waitSeconds: 0))
            ->toThrow(LockTimeoutException::class);
    } finally {
        $heldLock->release();
    }
});
