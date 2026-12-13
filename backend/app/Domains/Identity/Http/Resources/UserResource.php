<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Resources;

use App\Domains\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'status' => $this->status,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'profile' => $this->whenLoaded('profile', fn (): ?array => $this->profile !== null ? [
                'display_name' => $this->profile->display_name,
                'phone' => $this->profile->phone,
                'country_code' => $this->profile->country_code,
                'avatar_path' => $this->profile->avatar_path,
                'bio' => $this->profile->bio,
            ] : null),
            'financial_profile' => $this->whenLoaded('financialProfile', fn (): ?array => $this->financialProfile !== null ? [
                'base_currency_code' => $this->financialProfile->base_currency_code,
                'financial_year_start_month' => $this->financialProfile->financial_year_start_month,
                'financial_year_start_day' => $this->financialProfile->financial_year_start_day,
                'experience_mode' => $this->financialProfile->experience_mode,
                'default_rounding_mode' => $this->financialProfile->default_rounding_mode,
            ] : null),
            'settings' => $this->whenLoaded('settings', fn (): ?array => $this->settings !== null ? [
                'locale' => $this->settings->locale,
                'timezone' => $this->settings->timezone,
                'date_format' => $this->settings->date_format,
                'theme_preference' => $this->settings->theme_preference,
                'privacy_blur_default' => $this->settings->privacy_blur_default,
                'ai_insights_enabled' => $this->settings->ai_insights_enabled,
            ] : null),
            'onboarding_progress' => $this->whenLoaded('onboardingProgress', fn (): ?array => $this->onboardingProgress !== null ? [
                'current_step' => $this->onboardingProgress->current_step,
                'completed_steps' => $this->onboardingProgress->completed_steps,
                'is_completed' => $this->onboardingProgress->is_completed,
                'completed_at' => $this->onboardingProgress->completed_at?->toIso8601String(),
            ] : null),
        ];
    }
}
