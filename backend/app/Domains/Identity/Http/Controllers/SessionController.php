<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserSession;
use App\Domains\Identity\Services\SessionManagerService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use App\Shared\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

class SessionController
{
    public function __construct(
        private readonly SessionManagerService $sessionManager,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $resolved = $this->sessionManager->resolveCurrentIdentifier($request);
        $currentId = $resolved['identifier'];

        $sessions = UserSession::query()
            ->active()
            ->orderByDesc('last_active_at')
            ->get()
            ->map(static fn (UserSession $session): array => [
                'id' => $session->id,
                'session_type' => $session->session_type,
                'device_label' => $session->device_label,
                'ip_address' => $session->ip_address,
                'last_active_at' => $session->last_active_at->toIso8601String(),
                'created_at' => $session->created_at?->toIso8601String(),
                'is_current' => $currentId !== null && $session->session_identifier === $currentId,
            ])
            ->values()
            ->all();

        return ApiResponder::ok($sessions, ['count' => count($sessions)]);
    }

    public function destroy(int $id): JsonResponse
    {
        /** @var UserSession|null $session */
        $session = UserSession::query()->withoutTenantScope()->find($id);

        if ($session === null || Gate::denies('delete', $session)) {
            return ApiResponder::error(
                ErrorCode::NOT_FOUND,
                'The requested session was not found.',
                404,
            );
        }

        $this->sessionManager->revokeSession($session);
        $this->auditLogger->record('auth.session.revoked', $session->user_id, 'user_session', $session->id);

        return ApiResponder::ok([
            'message' => 'Session revoked successfully.',
            'revoked_session_id' => $session->id,
        ]);
    }

    public function destroyOthers(Request $request): JsonResponse
    {
        /** @var array{current_password: string} $validated */
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
        ]);

        /** @var User $user */
        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            return ApiResponder::error(
                ErrorCode::VALIDATION_FAILED,
                'The current password is incorrect.',
                422,
                ['current_password' => ['The current password is incorrect.']],
            );
        }

        $resolved = $this->sessionManager->resolveCurrentIdentifier($request);
        $revokedCount = $this->sessionManager->revokeOtherSessions($user, $resolved['identifier']);
        $this->auditLogger->record('auth.session.revoked_others', $user->id, 'user', $user->id, null, null, [
            'revoked_count' => $revokedCount,
        ]);

        return ApiResponder::ok([
            'message' => 'All other active sessions have been revoked.',
            'revoked_count' => $revokedCount,
        ]);
    }
}
