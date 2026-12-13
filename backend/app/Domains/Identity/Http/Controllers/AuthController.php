<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Controllers;

use App\Domains\Identity\Events\UserRegistered;
use App\Domains\Identity\Http\Requests\LoginRequest;
use App\Domains\Identity\Http\Requests\RegisterRequest;
use App\Domains\Identity\Http\Resources\UserResource;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\SessionManagerService;
use App\Domains\Identity\Services\UserProvisioningService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use App\Shared\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController
{
    private const MAX_LOGIN_ATTEMPTS = 5;

    private const LOGIN_DECAY_SECONDS = 60;

    public function __construct(
        private readonly UserProvisioningService $provisioningService,
        private readonly SessionManagerService $sessionManager,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        /** @var array{name: string, email: string, password: string, base_currency_code?: string|null, country_code?: string|null, device_name?: string|null} $validated */
        $validated = $request->validated();

        $user = $this->provisioningService->provision([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'base_currency_code' => $validated['base_currency_code'] ?? null,
            'country_code' => $validated['country_code'] ?? null,
        ]);

        event(new UserRegistered($user));
        $this->auditLogger->record('auth.registered', $user->id, 'user', $user->id);

        $payload = [
            'user' => (new UserResource($user))->resolve($request),
        ];

        $deviceName = $validated['device_name'] ?? null;
        if (is_string($deviceName) && $deviceName !== '') {
            $newToken = $user->createToken($deviceName);
            $payload['token'] = $newToken->plainTextToken;
            $this->sessionManager->recordSession($user, $request, $deviceName, (int) $newToken->accessToken->getKey());
        } else {
            Auth::guard('web')->login($user);
            if ($request->hasSession()) {
                $request->session()->regenerate();
            }
            $this->sessionManager->recordSession($user, $request);
        }

        return ApiResponder::created($payload);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        /** @var array{email: string, password: string, remember?: bool, device_name?: string|null} $validated */
        $validated = $request->validated();

        $throttleKey = 'finora:auth:login:'.sha1($validated['email'].'|'.($request->ip() ?? 'unknown'));

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {
            $retryAfter = RateLimiter::availableIn($throttleKey);

            return ApiResponder::error(
                ErrorCode::RATE_LIMIT_EXCEEDED,
                'Too many login attempts. Please try again later.',
                429,
                [],
                ['Retry-After' => (string) $retryAfter],
            );
        }

        /** @var User|null $user */
        $user = User::query()->where('email', $validated['email'])->first();

        if ($user === null || ! Hash::check($validated['password'], $user->password)) {
            RateLimiter::hit($throttleKey, self::LOGIN_DECAY_SECONDS);
            $this->auditLogger->record('auth.login.failed', $user?->id, 'user', $user?->id, null, null, ['email' => $validated['email']]);

            return ApiResponder::error(
                'INVALID_CREDENTIALS',
                'The provided credentials are incorrect.',
                401,
            );
        }

        if (! $user->isActive()) {
            return ApiResponder::error(
                'ACCOUNT_DEACTIVATED',
                'This account has been deactivated.',
                403,
            );
        }

        RateLimiter::clear($throttleKey);

        $user->forceFill(['last_login_at' => now()])->save();
        $user->load(['profile', 'financialProfile', 'settings', 'onboardingProgress']);
        $this->auditLogger->record('auth.login.succeeded', $user->id, 'user', $user->id);

        $payload = [
            'user' => (new UserResource($user))->resolve($request),
        ];

        $deviceName = $validated['device_name'] ?? null;
        if (is_string($deviceName) && $deviceName !== '') {
            $newToken = $user->createToken($deviceName);
            $payload['token'] = $newToken->plainTextToken;
            $this->sessionManager->recordSession($user, $request, $deviceName, (int) $newToken->accessToken->getKey());
        } else {
            Auth::guard('web')->login($user, (bool) ($validated['remember'] ?? false));
            if ($request->hasSession()) {
                $request->session()->regenerate();
            }
            $this->sessionManager->recordSession($user, $request);
        }

        return ApiResponder::ok($payload);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User|null $currentUser */
        $currentUser = $request->user();

        $resolved = $this->sessionManager->resolveCurrentIdentifier($request);
        $this->sessionManager->revokeByIdentifier($resolved['identifier']);

        if ($currentUser !== null) {
            $this->auditLogger->record('auth.logout', $currentUser->id, 'user', $currentUser->id);
        }

        $bearerToken = $request->bearerToken();
        if (is_string($bearerToken) && $bearerToken !== '') {
            PersonalAccessToken::findToken($bearerToken)?->delete();
        }

        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return ApiResponder::ok(['message' => 'Logged out successfully.']);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->load(['profile', 'financialProfile', 'settings', 'onboardingProgress']);

        return ApiResponder::ok([
            'user' => (new UserResource($user))->resolve($request),
        ]);
    }
}
