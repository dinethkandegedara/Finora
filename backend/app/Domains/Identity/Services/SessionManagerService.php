<?php

declare(strict_types=1);

namespace App\Domains\Identity\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class SessionManagerService
{
    private const TOUCH_THROTTLE_MINUTES = 5;

    /**
     * @return array{identifier: string|null, type: 'web'|'api_token'}
     */
    public function resolveCurrentIdentifier(Request $request): array
    {
        $bearerToken = $request->bearerToken();
        if (is_string($bearerToken) && $bearerToken !== '') {
            $token = PersonalAccessToken::findToken($bearerToken);
            if ($token !== null) {
                return [
                    'identifier' => 'token:'.$token->id,
                    'type' => 'api_token',
                ];
            }
        }

        if ($request->hasSession()) {
            return [
                'identifier' => 'web:'.$request->session()->getId(),
                'type' => 'web',
            ];
        }

        return [
            'identifier' => null,
            'type' => 'web',
        ];
    }

    public function recordSession(
        User $user,
        Request $request,
        ?string $deviceLabel = null,
        ?int $tokenId = null,
    ): ?UserSession {
        if ($tokenId !== null) {
            $identifier = 'token:'.$tokenId;
            $type = 'api_token';
        } else {
            $resolved = $this->resolveCurrentIdentifier($request);
            $identifier = $resolved['identifier'];
            $type = $resolved['type'];
        }

        if ($identifier === null) {
            return null;
        }

        $userAgent = mb_substr((string) ($request->userAgent() ?? ''), 0, 512);
        $label = ($deviceLabel !== null && trim($deviceLabel) !== '')
            ? mb_substr(trim($deviceLabel), 0, 150)
            : $this->parseDeviceLabel($userAgent);

        return UserSession::query()->withoutTenantScope()->updateOrCreate(
            ['session_identifier' => $identifier],
            [
                'user_id' => $user->id,
                'session_type' => $type,
                'device_label' => $label,
                'ip_address' => $request->ip(),
                'user_agent' => $userAgent !== '' ? $userAgent : null,
                'last_active_at' => now(),
                'revoked_at' => null,
            ],
        );
    }

    public function isCurrentSessionRevoked(Request $request): bool
    {
        $resolved = $this->resolveCurrentIdentifier($request);
        if ($resolved['identifier'] === null) {
            return false;
        }

        return UserSession::query()
            ->withoutTenantScope()
            ->where('session_identifier', $resolved['identifier'])
            ->whereNotNull('revoked_at')
            ->exists();
    }

    public function touchIfStale(User $user, Request $request): void
    {
        $resolved = $this->resolveCurrentIdentifier($request);
        if ($resolved['identifier'] === null) {
            return;
        }

        /** @var UserSession|null $session */
        $session = UserSession::query()
            ->withoutTenantScope()
            ->where('session_identifier', $resolved['identifier'])
            ->whereNull('revoked_at')
            ->first();

        if ($session === null) {
            $this->recordSession($user, $request);

            return;
        }

        if ($session->last_active_at->lt(now()->subMinutes(self::TOUCH_THROTTLE_MINUTES))) {
            $session->forceFill([
                'last_active_at' => now(),
                'ip_address' => $request->ip(),
            ])->save();
        }
    }

    public function revokeSession(UserSession $session): void
    {
        $session->forceFill(['revoked_at' => now()])->save();
        $this->invalidateUnderlyingCredential($session);
    }

    public function revokeOtherSessions(User $user, ?string $currentIdentifier): int
    {
        $query = UserSession::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at');

        if ($currentIdentifier !== null) {
            $query->where('session_identifier', '!=', $currentIdentifier);
        }

        $sessions = $query->get();
        foreach ($sessions as $session) {
            $this->revokeSession($session);
        }

        return $sessions->count();
    }

    public function revokeByIdentifier(?string $identifier): void
    {
        if ($identifier === null) {
            return;
        }

        /** @var UserSession|null $session */
        $session = UserSession::query()
            ->withoutTenantScope()
            ->where('session_identifier', $identifier)
            ->whereNull('revoked_at')
            ->first();

        if ($session !== null) {
            $this->revokeSession($session);
        }
    }

    private function invalidateUnderlyingCredential(UserSession $session): void
    {
        if (str_starts_with($session->session_identifier, 'token:')) {
            $tokenId = (int) substr($session->session_identifier, 6);
            if ($tokenId > 0) {
                PersonalAccessToken::query()->whereKey($tokenId)->delete();
            }

            return;
        }

        if (str_starts_with($session->session_identifier, 'web:') && config('session.driver') === 'database') {
            $laravelSessionId = substr($session->session_identifier, 4);
            DB::table((string) config('session.table', 'sessions'))
                ->where('id', $laravelSessionId)
                ->delete();
        }
    }

    private function parseDeviceLabel(string $userAgent): string
    {
        if ($userAgent === '') {
            return 'Web Browser';
        }

        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => 'Browser',
        };

        $os = match (true) {
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Macintosh') || str_contains($userAgent, 'Mac OS') => 'macOS',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'iPhone') || str_contains($userAgent, 'iPad') => 'iOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'Desktop',
        };

        return $browser.' on '.$os;
    }
}
