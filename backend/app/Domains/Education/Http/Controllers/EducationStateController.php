<?php

declare(strict_types=1);

namespace App\Domains\Education\Http\Controllers;

use App\Domains\Education\Http\Requests\UpdateEducationStateRequest;
use App\Domains\Education\Models\UserEducationState;
use App\Domains\Identity\Models\User;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EducationStateController
{
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $state = $this->firstOrCreateForUser($user->id);

        return ApiResponder::ok($this->formatState($state));
    }

    public function update(UpdateEducationStateRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $state = $this->firstOrCreateForUser($user->id);
        $validated = $request->validated();

        $checklist = $this->mergeChecklist(
            $state->onboarding_checklist_json ?? UserEducationState::defaultChecklist(),
            $validated['onboarding_checklist'] ?? null
        );

        $tours = $this->mergeTours(
            $state->completed_tours_json ?? UserEducationState::defaultTours(),
            $validated['complete_tour'] ?? null,
            $validated['skip_tour'] ?? null
        );

        $dismissedTips = $state->dismissed_tips_json ?? [];
        if (array_key_exists('dismissed_tips', $validated)) {
            $dismissedTips = array_values(array_unique($validated['dismissed_tips']));
        }
        if (isset($validated['dismiss_tip']) && ! in_array($validated['dismiss_tip'], $dismissedTips, true)) {
            $dismissedTips[] = $validated['dismiss_tip'];
        }

        $helpPrefs = array_merge(
            UserEducationState::defaultHelpPreferences(),
            $state->help_preferences_json ?? [],
            $validated['help_preferences'] ?? []
        );

        $state->update([
            'onboarding_checklist_json' => $checklist,
            'completed_tours_json' => $tours,
            'dismissed_tips_json' => array_slice($dismissedTips, 0, 100),
            'help_preferences_json' => $helpPrefs,
        ]);

        return ApiResponder::ok($this->formatState($state->refresh()));
    }

    public function reset(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $state = $this->firstOrCreateForUser($user->id);

        $checklist = $state->onboarding_checklist_json ?? UserEducationState::defaultChecklist();
        $checklist['dismissed'] = false;

        $state->update([
            'onboarding_checklist_json' => $checklist,
            'completed_tours_json' => UserEducationState::defaultTours(),
            'dismissed_tips_json' => [],
        ]);

        return ApiResponder::ok($this->formatState($state->refresh()));
    }

    private function firstOrCreateForUser(int $userId): UserEducationState
    {
        return UserEducationState::query()->firstOrCreate(
            ['user_id' => $userId],
            [
                'onboarding_checklist_json' => UserEducationState::defaultChecklist(),
                'completed_tours_json' => UserEducationState::defaultTours(),
                'dismissed_tips_json' => [],
                'help_preferences_json' => UserEducationState::defaultHelpPreferences(),
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>|null  $patch
     * @return array<string, mixed>
     */
    private function mergeChecklist(array $current, ?array $patch): array
    {
        $defaults = UserEducationState::defaultChecklist();
        $mergedSteps = array_merge(
            is_array($defaults['steps'] ?? null) ? $defaults['steps'] : [],
            is_array($current['steps'] ?? null) ? $current['steps'] : []
        );

        $dismissed = (bool) ($current['dismissed'] ?? false);

        if (is_array($patch)) {
            if (array_key_exists('dismissed', $patch)) {
                $dismissed = (bool) $patch['dismissed'];
            }
            if (isset($patch['steps']) && is_array($patch['steps'])) {
                foreach (UpdateEducationStateRequest::ALLOWED_CHECKLIST_STEPS as $stepKey) {
                    if (array_key_exists($stepKey, $patch['steps'])) {
                        $mergedSteps[$stepKey] = (bool) $patch['steps'][$stepKey];
                    }
                }
            }
        }

        return [
            'dismissed' => $dismissed,
            'steps' => $mergedSteps,
        ];
    }

    /**
     * @param  array<string, mixed>  $current
     * @return array<string, list<string>>
     */
    private function mergeTours(array $current, ?string $completeTour, ?string $skipTour): array
    {
        /** @var list<string> $completed */
        $completed = is_array($current['completed'] ?? null) ? array_values($current['completed']) : [];
        /** @var list<string> $skipped */
        $skipped = is_array($current['skipped'] ?? null) ? array_values($current['skipped']) : [];

        if ($completeTour !== null) {
            if (! in_array($completeTour, $completed, true)) {
                $completed[] = $completeTour;
            }
            $skipped = array_values(array_filter($skipped, static fn (string $id): bool => $id !== $completeTour));
        }

        if ($skipTour !== null) {
            if (! in_array($skipTour, $skipped, true) && ! in_array($skipTour, $completed, true)) {
                $skipped[] = $skipTour;
            }
        }

        return [
            'completed' => $completed,
            'skipped' => $skipped,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatState(UserEducationState $state): array
    {
        return [
            'onboarding_checklist' => $this->mergeChecklist(
                $state->onboarding_checklist_json ?? UserEducationState::defaultChecklist(),
                null
            ),
            'completed_tours' => $this->mergeTours(
                $state->completed_tours_json ?? UserEducationState::defaultTours(),
                null,
                null
            ),
            'dismissed_tips' => array_values($state->dismissed_tips_json ?? []),
            'help_preferences' => array_merge(
                UserEducationState::defaultHelpPreferences(),
                $state->help_preferences_json ?? []
            ),
            'updated_at' => $state->updated_at?->toIso8601String(),
        ];
    }
}
