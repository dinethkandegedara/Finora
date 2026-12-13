<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Requests;

use App\Domains\Identity\Services\OnboardingService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveOnboardingStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $currency = $this->input('base_currency_code');
        $country = $this->input('country_code');

        $merge = [];
        if (is_string($currency) && trim($currency) !== '') {
            $merge['base_currency_code'] = strtoupper(trim($currency));
        }
        if (is_string($country) && trim($country) !== '') {
            $merge['country_code'] = strtoupper(trim($country));
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'step' => ['required', 'string', Rule::in(OnboardingService::STEPS)],
            'country_code' => [
                'sometimes',
                'nullable',
                'string',
                'size:2',
                Rule::exists('countries', 'code')->where('is_active', true),
            ],
            'base_currency_code' => [
                'sometimes',
                'string',
                'size:3',
                Rule::exists('currencies', 'code')->where('is_active', true),
            ],
            'timezone' => ['sometimes', 'string', 'timezone:all'],
            'locale' => ['sometimes', 'string', 'min:2', 'max:16'],
            'financial_year_start_month' => ['sometimes', 'integer', 'between:1,12'],
            'financial_year_start_day' => ['sometimes', 'integer', 'between:1,28'],
            'experience_mode' => ['sometimes', 'string', Rule::in(['essential', 'balanced', 'advanced'])],
            'theme_preference' => ['sometimes', 'string', Rule::in(UpdateSettingsRequest::ALLOWED_THEMES)],
            'privacy_blur_default' => ['sometimes', 'boolean'],
        ];
    }
}
