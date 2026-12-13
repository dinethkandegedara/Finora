<?php

declare(strict_types=1);

namespace App\Domains\Identity\Services;

use App\Domains\Identity\Models\FinancialProfile;
use App\Domains\Identity\Models\OnboardingProgress;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserProfile;
use App\Domains\Identity\Models\UserSetting;
use App\Domains\Reference\Models\Country;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class UserProvisioningService
{
    /**
     * Atomically creates a User along with default UserProfile, FinancialProfile,
     * UserSetting, and OnboardingProgress inside a single database transaction.
     *
     * @param  array{
     *     name: string,
     *     email: string,
     *     password: string,
     *     country_code?: string|null,
     *     base_currency_code?: string|null,
     *     locale?: string|null,
     *     timezone?: string|null,
     *     financial_year_start_month?: int|null,
     *     financial_year_start_day?: int|null,
     *     experience_mode?: string|null
     * }  $data
     */
    public function provision(array $data): User
    {
        $fyMonth = $data['financial_year_start_month'] ?? null;
        $fyDay = $data['financial_year_start_day'] ?? null;

        if ($fyMonth !== null && ($fyMonth < 1 || $fyMonth > 12)) {
            throw new InvalidArgumentException('financial_year_start_month must be between 1 and 12.');
        }

        if ($fyDay !== null && ($fyDay < 1 || $fyDay > 28)) {
            throw new InvalidArgumentException('financial_year_start_day must be between 1 and 28.');
        }

        return DB::transaction(static function () use ($data, $fyMonth, $fyDay): User {
            $countryCode = isset($data['country_code']) ? strtoupper(trim($data['country_code'])) : null;
            $country = $countryCode !== null && $countryCode !== ''
                ? Country::query()->find($countryCode)
                : null;

            $baseCurrency = isset($data['base_currency_code']) && trim($data['base_currency_code']) !== ''
                ? strtoupper(trim($data['base_currency_code']))
                : ($country !== null && $country->default_currency_code !== null ? $country->default_currency_code : 'USD');

            $resolvedFyMonth = $fyMonth ?? ($country !== null ? $country->default_fy_start_month : 1);
            $resolvedFyDay = $fyDay ?? ($country !== null ? $country->default_fy_start_day : 1);
            $resolvedLocale = $data['locale'] ?? ($country !== null ? $country->default_locale : 'en');
            $resolvedTimezone = $data['timezone'] ?? ($country !== null ? $country->default_timezone : 'UTC');

            $user = User::query()->create([
                'name' => trim($data['name']),
                'email' => mb_strtolower(trim($data['email'])),
                'password' => $data['password'],
                'status' => 'active',
            ]);

            UserProfile::query()->create([
                'user_id' => $user->id,
                'display_name' => trim($data['name']),
                'country_code' => $countryCode,
            ]);

            FinancialProfile::query()->create([
                'user_id' => $user->id,
                'base_currency_code' => $baseCurrency,
                'financial_year_start_month' => $resolvedFyMonth,
                'financial_year_start_day' => $resolvedFyDay,
                'experience_mode' => $data['experience_mode'] ?? 'essential',
                'default_rounding_mode' => 'HALF_UP',
            ]);

            UserSetting::query()->create([
                'user_id' => $user->id,
                'locale' => $resolvedLocale,
                'timezone' => $resolvedTimezone,
                'date_format' => 'Y-m-d',
                'theme_preference' => 'theme1',
                'privacy_blur_default' => false,
                'ai_insights_enabled' => false,
            ]);

            OnboardingProgress::query()->create([
                'user_id' => $user->id,
                'current_step' => 'welcome_profile',
                'completed_steps' => [],
                'is_completed' => false,
                'completed_at' => null,
            ]);

            return $user->load([
                'profile',
                'financialProfile',
                'settings',
                'onboardingProgress',
            ]);
        });
    }
}
