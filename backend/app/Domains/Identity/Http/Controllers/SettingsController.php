<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Controllers;

use App\Domains\Identity\Http\Requests\UpdateSettingsRequest;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\ProfileUpdateService;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController
{
    public function __construct(
        private readonly ProfileUpdateService $profileService,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $settings = $user->settings()->firstOrFail();

        return ApiResponder::ok([
            'locale' => $settings->locale,
            'timezone' => $settings->timezone,
            'date_format' => $settings->date_format,
            'theme_preference' => $settings->theme_preference,
            'privacy_blur_default' => $settings->privacy_blur_default,
            'ai_insights_enabled' => $settings->ai_insights_enabled,
        ]);
    }

    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $settings = $this->profileService->updateSettings($user, $request->validated());

        return ApiResponder::ok([
            'locale' => $settings->locale,
            'timezone' => $settings->timezone,
            'date_format' => $settings->date_format,
            'theme_preference' => $settings->theme_preference,
            'privacy_blur_default' => $settings->privacy_blur_default,
            'ai_insights_enabled' => $settings->ai_insights_enabled,
        ]);
    }
}
