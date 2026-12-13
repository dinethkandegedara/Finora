<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $country = $this->input('country_code');
        if (is_string($country) && trim($country) !== '') {
            $this->merge(['country_code' => strtoupper(trim($country))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['prohibited'],
            'name' => ['sometimes', 'string', 'min:2', 'max:150'],
            'display_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'country_code' => [
                'sometimes',
                'nullable',
                'string',
                'size:2',
                Rule::exists('countries', 'code')->where('is_active', true),
            ],
            'bio' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
