<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Controllers;

use App\Domains\Identity\Http\Requests\SaveOnboardingStepRequest;
use App\Domains\Identity\Models\OnboardingProgress;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\OnboardingService;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OnboardingController
{
    public function __construct(
        private readonly OnboardingService $onboardingService,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $progress = $this->onboardingService->getProgress($user);

        return ApiResponder::ok($this->format($progress));
    }

    public function saveStep(SaveOnboardingStepRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        /** @var string $step */
        $step = $validated['step'];

        $progress = $this->onboardingService->saveStep($user, $step, $validated);

        return ApiResponder::ok($this->format($progress));
    }

    public function complete(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $progress = $this->onboardingService->complete($user, skipped: false);

        return ApiResponder::ok($this->format($progress));
    }

    public function skip(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $progress = $this->onboardingService->complete($user, skipped: true);

        return ApiResponder::ok($this->format($progress));
    }

    /**
     * @return array<string, mixed>
     */
    private function format(OnboardingProgress $progress): array
    {
        return [
            'current_step' => $progress->current_step,
            'completed_steps' => $progress->completed_steps,
            'is_completed' => $progress->is_completed,
            'completed_at' => $progress->completed_at?->toIso8601String(),
        ];
    }
}
