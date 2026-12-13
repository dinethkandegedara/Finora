<?php

declare(strict_types=1);

namespace App\Domains\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        $currency = $this->input('base_currency_code');
        $country = $this->input('country_code');

        $this->merge([
            'email' => is_string($email) ? mb_strtolower(trim($email)) : $email,
            'base_currency_code' => is_string($currency) && trim($currency) !== '' ? strtoupper(trim($currency)) : null,
            'country_code' => is_string($country) && trim($country) !== '' ? strtoupper(trim($country)) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => [
                'required',
                'string',
                'confirmed',
                Password::min(10)->mixedCase()->numbers()->symbols(),
            ],
            'base_currency_code' => [
                'nullable',
                'string',
                'size:3',
                Rule::exists('currencies', 'code')->where('is_active', true),
            ],
            'country_code' => [
                'nullable',
                'string',
                'size:2',
                Rule::exists('countries', 'code')->where('is_active', true),
            ],
            'device_name' => ['nullable', 'string', 'max:120'],
        ];
    }
}
