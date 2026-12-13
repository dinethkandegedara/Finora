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
        $type = (string) $this->input('account_type', '');

        $rules = [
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

        if ($type === AccountType::CREDIT_CARD->value) {
            $rules['metadata.credit_limit'] = ['nullable', 'numeric', 'gt:0'];
            $rules['metadata.statement_day'] = ['nullable', 'integer', 'between:1,28'];
            $rules['metadata.payment_due_day'] = ['nullable', 'integer', 'between:1,28'];
            $rules['metadata.minimum_payment_percent'] = ['nullable', 'numeric', 'between:0,100'];
            $rules['metadata.apr_rate'] = ['nullable', 'numeric', 'between:0,100'];
        } elseif ($type === AccountType::FIXED_DEPOSIT->value) {
            $rules['metadata.interest_rate'] = ['nullable', 'numeric', 'min:0', 'max:100'];
            $rules['metadata.compounding_frequency'] = ['nullable', 'string', Rule::in(['monthly', 'quarterly', 'annually', 'at_maturity'])];
            $rules['metadata.start_date'] = ['nullable', 'date_format:Y-m-d'];
            $rules['metadata.maturity_date'] = ['nullable', 'date_format:Y-m-d', 'after:metadata.start_date'];
            $rules['metadata.auto_renew'] = ['nullable', 'boolean'];
            $rules['metadata.early_withdrawal_penalty_percent'] = ['nullable', 'numeric', 'between:0,100'];
        } elseif ($type === AccountType::INVESTMENT->value) {
            $rules['metadata.broker_name'] = ['nullable', 'string', 'max:120'];
            $rules['metadata.account_subtype'] = ['nullable', 'string', Rule::in(['stocks', 'crypto', 'mutual_fund', 'mixed'])];
        }

        return $rules;
    }
}
