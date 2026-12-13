<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Http\Requests;

use App\Domains\Accounts\Enums\AccountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFinancialAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $currency = $this->input('currency_code');
        if (is_string($currency) && trim($currency) !== '') {
            $this->merge(['currency_code' => strtoupper(trim($currency))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'account_type' => ['required', 'string', Rule::in(array_column(AccountType::cases(), 'value'))],
            'currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')->where('is_active', true)],
            'institution_name' => ['nullable', 'string', 'max:120'],
            'account_number_masked' => ['nullable', 'string', 'max:32'],
            'opening_balance' => ['sometimes', 'string', 'max:30', 'regex:/^[+-]?\d+(?:\.\d{1,4})?$/'],
            'opening_balance_date' => ['sometimes', 'date_format:Y-m-d'],
            'opening_fx_rate' => ['nullable', 'string', 'max:30', 'regex:/^\d+(?:\.\d{1,10})?$/'],
            'include_in_net_worth' => ['sometimes', 'boolean'],
            'include_in_budget_pool' => ['sometimes', 'boolean'],
            'is_liquid' => ['sometimes', 'boolean'],
            'metadata' => ['nullable', 'array'],
            'color_token' => ['nullable', 'string', 'max:32'],
            'icon_key' => ['nullable', 'string', 'max:64'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ];
    }
}
