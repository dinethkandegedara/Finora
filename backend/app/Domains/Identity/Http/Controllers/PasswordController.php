<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Controllers;

use App\Domains\Identity\Http\Requests\ForgotPasswordRequest;
use App\Domains\Identity\Http\Requests\ResetPasswordRequest;
use App\Domains\Identity\Http\Requests\UpdatePasswordRequest;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use App\Shared\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class PasswordController
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        /** @var array{email: string} $validated */
        $validated = $request->validated();

        /** @var User|null $user */
        $user = User::query()->where('email', $validated['email'])->first();

        if ($user !== null && $user->isActive()) {
            $token = Password::broker()->createToken($user);
            $user->sendPasswordResetNotification($token);
            $this->auditLogger->record('auth.password.reset_requested', $user->id, 'user', $user->id);
        }

        return ApiResponder::ok([
            'message' => 'If an account matches that email, a password reset link has been sent.',
        ]);
    }

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        /** @var array{token: string, email: string, password: string} $validated */
        $validated = $request->validated();

        $status = Password::broker()->reset(
            [
                'token' => $validated['token'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'password_confirmation' => $validated['password'],
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                // Revoke all previously issued Sanctum API tokens immediately
                $user->tokens()->delete();
                $this->auditLogger->record('auth.password.reset', $user->id, 'user', $user->id);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return ApiResponder::error(
                ErrorCode::VALIDATION_FAILED,
                'The password reset token is invalid or has expired.',
                422,
                ['token' => ['The password reset token is invalid or has expired.']],
            );
        }

        return ApiResponder::ok([
            'message' => 'Your password has been reset successfully.',
        ]);
    }

    public function update(UpdatePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{current_password: string, password: string, revoke_other_sessions?: bool} $validated */
        $validated = $request->validated();

        if (! Hash::check($validated['current_password'], $user->password)) {
            return ApiResponder::error(
                ErrorCode::VALIDATION_FAILED,
                'The current password is incorrect.',
                422,
                ['current_password' => ['The current password is incorrect.']],
            );
        }

        if (Hash::check($validated['password'], $user->password)) {
            return ApiResponder::error(
                ErrorCode::VALIDATION_FAILED,
                'The new password must be different from your current password.',
                422,
                ['password' => ['The new password must be different from your current password.']],
            );
        }

        $user->forceFill([
            'password' => $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();

        if ((bool) ($validated['revoke_other_sessions'] ?? false)) {
            $bearerToken = $request->bearerToken();
            $currentTokenId = is_string($bearerToken) && $bearerToken !== ''
                ? PersonalAccessToken::findToken($bearerToken)?->id
                : null;

            $query = $user->tokens();
            if ($currentTokenId !== null) {
                $query->where('id', '!=', $currentTokenId);
            }
            $query->delete();
        }

        $this->auditLogger->record('auth.password.changed', $user->id, 'user', $user->id, null, null, [
            'revoke_other_sessions' => (bool) ($validated['revoke_other_sessions'] ?? false),
        ]);

        return ApiResponder::ok([
            'message' => 'Password updated successfully.',
        ]);
    }
}
