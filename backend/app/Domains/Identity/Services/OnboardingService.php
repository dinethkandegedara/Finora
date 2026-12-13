<?php

declare(strict_types=1);

namespace App\Domains\Identity\Services;

use App\Domains\Identity\Models\FinancialProfile;
use App\Domains\Identity\Models\OnboardingProgress;
use App\Domains\Identity\Models\User;
use App\Domains\Reference\Models\Currency;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class OnboardingService
{
    /**
     * @var list<string>
     */
    public const STEPS = [
        'welcome_profile',
        'financial_year',
        'appearance',
        'ready',
    ];

    public function __construct(
        private readonly ProfileUpdateService $profileService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function getProgress(User $user): OnboardingProgress
    {
        /** @var OnboardingProgress $progress */
        $progress = $user->onboardingProgress()->firstOrCreate(
            ['user_id' => $user->id],
            [
                'current_step' => self::STEPS[0],
                'completed_steps' => [],
                'is_completed' => false,
                'completed_at' => null,
            ],
        );

        return $progress;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveStep(User $user, string $step, array $data): OnboardingProgress
    {
        return DB::transaction(function () use ($user, $step, $data): OnboardingProgress {
            $progress = $this->getProgress($user);

            if ($step === 'welcome_profile') {
                $this->profileService->updateProfile($user, array_intersect_key($data, array_flip(['country_code'])));
                $this->profileService->updateFinancialProfile($user, array_intersect_key($data, array_flip(['base_currency_code'])));
                $this->profileService->updateSettings($user, array_intersect_key($data, array_flip(['timezone', 'locale'])));
            } elseif ($step === 'financial_year') {
                $this->profileService->updateFinancialProfile($user, array_intersect_key($data, array_flip([
                    'financial_year_start_month',
                    'financial_year_start_day',
                    'experience_mode',
                ])));
            } elseif ($step === 'appearance') {
                $this->profileService->updateSettings($user, array_intersect_key($data, array_flip([
                    'theme_preference',
                    'privacy_blur_default',
                ])));
            }

            $completed = $progress->completed_steps;
            if (! in_array($step, $completed, true)) {
                $completed[] = $step;
            }

            $currentIndex = array_search($step, self::STEPS, true);
            $nextStep = is_int($currentIndex) && isset(self::STEPS[$currentIndex + 1])
                ? self::STEPS[$currentIndex + 1]
                : 'ready';

            $progress->forceFill([
                'completed_steps' => $completed,
                'current_step' => $nextStep,
            ])->save();

            return $progress->refresh();
        });
    }

    public function complete(User $user, bool $skipped = false): OnboardingProgress
    {
        $progress = $this->getProgress($user);

        if ($progress->is_completed) {
            return $progress;
        }

        /** @var FinancialProfile|null $financialProfile */
        $financialProfile = $user->financialProfile()->first();
        $baseCurrency = $financialProfile?->base_currency_code;

        if ($baseCurrency === null || ! Currency::query()->active()->where('code', $baseCurrency)->exists()) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'A valid active base currency must be configured before completing onboarding.',
                422,
                ['base_currency_code' => ['Select a valid active base currency first.']],
            );
        }

        $completed = $progress->completed_steps;
        if (! in_array('ready', $completed, true)) {
            $completed[] = 'ready';
        }

        $progress->forceFill([
            'current_step' => 'ready',
            'completed_steps' => $completed,
            'is_completed' => true,
            'completed_at' => now(),
        ])->save();

        $this->auditLogger->record(
            eventType: $skipped ? 'onboarding.skipped' : 'onboarding.completed',
            userId: $user->id,
            auditableType: 'onboarding_progress',
            auditableId: $progress->id,
            metadata: ['base_currency_code' => $baseCurrency],
        );

        return $progress->refresh();
    }
}
