<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController
{
    public function send(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return ApiResponder::ok([
                'message' => 'Email address is already verified.',
                'verified' => true,
            ]);
        }

        $user->sendEmailVerificationNotification();

        return ApiResponder::ok([
            'message' => 'Verification link sent.',
            'verified' => false,
        ]);
    }

    public function verify(Request $request, int $id, string $hash): JsonResponse
    {
        /** @var User|null $user */
        $user = User::query()->find($id);

        if ($user === null || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return ApiResponder::error(
                ErrorCode::FORBIDDEN,
                'Invalid email verification link.',
                403,
            );
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return ApiResponder::ok([
            'message' => 'Email address verified successfully.',
            'verified' => true,
        ]);
    }
}
