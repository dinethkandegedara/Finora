<?php

declare(strict_types=1);

namespace App\Domains\Income\Http\Requests;

use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Income\Enums\DeductionType;
use App\Domains\Income\Enums\IncomeStabilityType;
use App\Domains\Income\Enums\IncomeType;
use App\Domains\Income\Enums\PayCadence;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateIncomeSourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $userId = (int) $this->user()?->id;

        return [
            'name' => ['sometimes', 'string', 'max:120'],
            'income_type' => ['sometimes', 'string', Rule::in(IncomeType::values())],
            'stability_type' => ['sometimes', 'string', Rule::in(IncomeStabilityType::values())],
            'pay_cadence' => ['sometimes', 'string', Rule::in(PayCadence::values())],
            'payer_name' => ['nullable', 'string', 'max:140'],
            'default_currency_code' => ['sometimes', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'default_financial_account_id' => [
                'nullable',
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $userId),
            ],
            'default_category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('user_id', $userId)
                    ->where('domain_type', CategoryDomainType::INCOME->value),
            ],
            'expected_gross_amount' => ['nullable', 'numeric', 'min:0.0001'],
            'expected_net_amount' => ['nullable', 'numeric', 'min:0'],
            'expected_pay_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'default_deductions_json' => ['nullable', 'array'],
            'default_deductions_json.*.deduction_type' => ['required_with:default_deductions_json', 'string', Rule::in(DeductionType::values())],
            'default_deductions_json.*.label' => ['required_with:default_deductions_json', 'string', 'max:100'],
            'default_deductions_json.*.mode' => ['sometimes', 'string', 'in:fixed,percent'],
            'default_deductions_json.*.amount' => ['nullable', 'numeric', 'min:0'],
            'default_deductions_json.*.percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'default_deductions_json.*.expense_category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('user_id', $userId)
                    ->where('domain_type', CategoryDomainType::EXPENSE->value),
            ],
            'default_deductions_json.*.destination_account_id' => [
                'nullable',
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $userId),
            ],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $gross = $this->input('expected_gross_amount');
            $net = $this->input('expected_net_amount');

            if ($gross !== null && $net !== null && is_numeric($gross) && is_numeric($net)) {
                if (BigDecimal::of((string) $net)->isGreaterThan(BigDecimal::of((string) $gross))) {
                    $v->errors()->add('expected_net_amount', 'Expected net amount cannot exceed expected gross amount.');
                }
            }
        });
    }
}
