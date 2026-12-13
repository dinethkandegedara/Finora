<?php

declare(strict_types=1);

namespace App\Domains\Identity\Services;

use App\Domains\Identity\Models\FinancialProfile;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserProfile;
use App\Domains\Identity\Models\UserSetting;
use App\Shared\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class ProfileUpdateService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(User $user, array $data): User
    {
        return DB::transaction(static function () use ($user, $data): User {
            if (array_key_exists('name', $data) && is_string($data['name'])) {
                $user->forceFill(['name' => trim($data['name'])])->save();
            }

            /** @var UserProfile $profile */
            $profile = $user->profile()->firstOrCreate(['user_id' => $user->id]);

            $profileFields = array_intersect_key($data, array_flip([
                'display_name',
                'phone',
                'country_code',
                'bio',
            ]));

            if ($profileFields !== []) {
                $profile->fill($profileFields)->save();
            }

            return $user->fresh(['profile', 'financialProfile', 'settings', 'onboardingProgress']) ?? $user;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateFinancialProfile(User $user, array $data): FinancialProfile
    {
        /** @var FinancialProfile $financialProfile */
        $financialProfile = $user->financialProfile()->firstOrCreate([
            'user_id' => $user->id,
        ], [
            'base_currency_code' => 'USD',
            'financial_year_start_month' => 1,
            'financial_year_start_day' => 1,
            'experience_mode' => 'essential',
            'default_rounding_mode' => 'HALF_UP',
        ]);

        $oldSnapshot = [
            'base_currency_code' => $financialProfile->base_currency_code,
            'financial_year_start_month' => $financialProfile->financial_year_start_month,
            'financial_year_start_day' => $financialProfile->financial_year_start_day,
            'experience_mode' => $financialProfile->experience_mode,
        ];

        $updates = array_intersect_key($data, array_flip([
            'base_currency_code',
            'financial_year_start_month',
            'financial_year_start_day',
            'experience_mode',
        ]));

        if ($updates !== []) {
            $financialProfile->fill($updates)->save();
        }

        $currencyChanged = $oldSnapshot['base_currency_code'] !== $financialProfile->base_currency_code;
        $fyChanged = $oldSnapshot['financial_year_start_month'] !== $financialProfile->financial_year_start_month
            || $oldSnapshot['financial_year_start_day'] !== $financialProfile->financial_year_start_day;

        if ($currencyChanged) {
            $this->auditLogger->record(
                eventType: 'financial_profile.base_currency_changed',
                userId: $user->id,
                auditableType: 'financial_profile',
                auditableId: $financialProfile->id,
                oldValues: ['base_currency_code' => $oldSnapshot['base_currency_code']],
                newValues: ['base_currency_code' => $financialProfile->base_currency_code],
            );
        }

        if ($fyChanged) {
            $this->auditLogger->record(
                eventType: 'financial_profile.financial_year_changed',
                userId: $user->id,
                auditableType: 'financial_profile',
                auditableId: $financialProfile->id,
                oldValues: [
                    'financial_year_start_month' => $oldSnapshot['financial_year_start_month'],
                    'financial_year_start_day' => $oldSnapshot['financial_year_start_day'],
                ],
                newValues: [
                    'financial_year_start_month' => $financialProfile->financial_year_start_month,
                    'financial_year_start_day' => $financialProfile->financial_year_start_day,
                ],
            );
        }

        return $financialProfile->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSettings(User $user, array $data): UserSetting
    {
        /** @var UserSetting $settings */
        $settings = $user->settings()->firstOrCreate(['user_id' => $user->id]);

        $oldAiOptIn = $settings->ai_insights_enabled;

        $updates = array_intersect_key($data, array_flip([
            'locale',
            'timezone',
            'date_format',
            'theme_preference',
            'privacy_blur_default',
            'ai_insights_enabled',
        ]));

        if ($updates !== []) {
            $settings->fill($updates)->save();
        }

        if ($oldAiOptIn !== $settings->ai_insights_enabled) {
            $this->auditLogger->record(
                eventType: 'settings.ai_insights_toggled',
                userId: $user->id,
                auditableType: 'user_setting',
                auditableId: $settings->id,
                oldValues: ['ai_insights_enabled' => $oldAiOptIn],
                newValues: ['ai_insights_enabled' => $settings->ai_insights_enabled],
            );
        }

        return $settings->refresh();
    }
}
