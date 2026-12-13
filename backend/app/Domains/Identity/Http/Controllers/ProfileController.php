<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Controllers;

use App\Domains\Identity\Http\Requests\UpdateProfileRequest;
use App\Domains\Identity\Http\Resources\UserResource;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\ProfileUpdateService;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController
{
    public function __construct(
        private readonly ProfileUpdateService $profileService,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->load(['profile', 'financialProfile', 'settings', 'onboardingProgress']);

        return ApiResponder::ok([
            'user' => (new UserResource($user))->resolve($request),
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updated = $this->profileService->updateProfile($user, $request->validated());

        return ApiResponder::ok([
            'user' => (new UserResource($updated))->resolve($request),
        ]);
    }
}
