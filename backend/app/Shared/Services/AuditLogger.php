<?php

declare(strict_types=1);

namespace App\Shared\Services;

use App\Shared\Http\Middleware\AttachRequestId;
use App\Shared\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogger
{
    /**
     * @var list<string>
     */
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'token',
        'secret',
        'two_factor_secret',
        'recovery_codes',
        'remember_token',
        'authorization',
    ];

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     * @param  array<string, mixed>|null  $metadata
     */
    public function record(
        string $eventType,
        ?int $userId = null,
        ?string $auditableType = null,
        ?int $auditableId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?array $metadata = null,
    ): AuditLog {
        $request = app()->bound('request') ? app('request') : null;
        $requestId = null;
        $ipAddress = null;
        $userAgent = null;

        if ($request instanceof Request) {
            $rawReqId = $request->attributes->get(AttachRequestId::ATTRIBUTE_NAME);
            $requestId = is_string($rawReqId) && $rawReqId !== '' ? mb_substr($rawReqId, 0, 36) : null;
            $ipAddress = $request->ip();
            $rawUa = $request->userAgent();
            $userAgent = is_string($rawUa) && $rawUa !== '' ? mb_substr($rawUa, 0, 512) : null;
        }

        return AuditLog::query()->create([
            'user_id' => $userId,
            'event_type' => mb_substr($eventType, 0, 80),
            'auditable_type' => $auditableType !== null ? mb_substr($auditableType, 0, 80) : null,
            'auditable_id' => $auditableId,
            'request_id' => $requestId,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'old_values' => $oldValues !== null ? $this->scrub($oldValues) : null,
            'new_values' => $newValues !== null ? $this->scrub($newValues) : null,
            'metadata' => $metadata !== null ? $this->scrub($metadata) : null,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function scrub(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            $lowerKey = mb_strtolower((string) $key);

            if ($this->isSensitiveKey($lowerKey)) {
                $result[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                /** @var array<string, mixed> $nested */
                $nested = $value;
                $result[$key] = $this->scrub($nested);

                continue;
            }

            $result[$key] = $value;
        }

        return $result;
    }

    private function isSensitiveKey(string $lowerKey): bool
    {
        foreach (self::SENSITIVE_KEYS as $sensitive) {
            if ($lowerKey === $sensitive || str_contains($lowerKey, $sensitive)) {
                return true;
            }
        }

        return false;
    }
}
