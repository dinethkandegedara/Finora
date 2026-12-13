<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFinancialProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $currency = $this->input('base_currency_code');
        if (is_string($currency) && trim($currency) !== '') {
            $this->merge(['base_currency_code' => strtoupper(trim($currency))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['prohibited'],
            'base_currency_code' => [
                'sometimes',
                'string',
                'size:3',
                Rule::exists('currencies', 'code')->where('is_active', true),
            ],
            'financial_year_start_month' => ['sometimes', 'integer', 'between:1,12'],
            'financial_year_start_day' => ['sometimes', 'integer', 'between:1,28'],
            'experience_mode' => ['sometimes', 'string', Rule::in(['essential', 'balanced', 'advanced'])],
            'confirm_base_currency_change' => ['sometimes', 'boolean'],
        ];
    }
}
