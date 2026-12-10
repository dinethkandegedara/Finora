<?php

declare(strict_types=1);

namespace App\Shared\Services;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

class DistributedLockService
{
    public const string KEY_PREFIX = 'finora:lock:';

    public function ledgerKeyForUser(int $userId): string
    {
        return 'ledger:u:'.$userId;
    }

    public function fullKey(string $key): string
    {
        return self::KEY_PREFIX.ltrim($key, ':');
    }

    public function acquire(string $key, int $ttlSeconds = 10): Lock
    {
        return Cache::lock($this->fullKey($key), $ttlSeconds);
    }

    /**
     * @template TResult
     *
     * @param  callable(): TResult  $callback
     * @return TResult
     */
    public function run(
        string $key,
        callable $callback,
        int $ttlSeconds = 10,
        int $waitSeconds = 5,
    ): mixed {
        return $this->acquire($key, $ttlSeconds)->block($waitSeconds, $callback);
    }
}
