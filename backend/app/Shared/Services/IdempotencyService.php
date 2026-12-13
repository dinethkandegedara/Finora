<?php

declare(strict_types=1);

namespace App\Shared\Services;

use App\Shared\Models\IdempotencyRecord;
use Illuminate\Http\Request;

class IdempotencyService
{
    public function hashEndpoint(Request $request): string
    {
        return hash('sha256', strtoupper($request->method()).'|'.ltrim($request->path(), '/'));
    }

    public function hashPayload(Request $request): string
    {
        return hash('sha256', (string) $request->getContent());
    }

    public function findActive(int $userId, string $key, string $endpointHash): ?IdempotencyRecord
    {
        /** @var IdempotencyRecord|null $record */
        $record = IdempotencyRecord::query()
            ->where('user_id', $userId)
            ->where('idempotency_key', $key)
            ->where('endpoint_hash', $endpointHash)
            ->where('expires_at', '>', now())
            ->first();

        return $record;
    }

    public function store(
        int $userId,
        string $key,
        string $endpointHash,
        string $payloadHash,
        int $status,
        string $body,
        int $ttlHours = 24,
    ): IdempotencyRecord {
        return IdempotencyRecord::query()->updateOrCreate(
            [
                'user_id' => $userId,
                'idempotency_key' => $key,
                'endpoint_hash' => $endpointHash,
            ],
            [
                'request_payload_hash' => $payloadHash,
                'response_status' => $status,
                'response_body' => $body,
                'expires_at' => now()->addHours($ttlHours),
                'created_at' => now(),
            ],
        );
    }

    public function pruneExpired(): int
    {
        return IdempotencyRecord::query()
            ->where('expires_at', '<=', now())
            ->delete();
    }
}
