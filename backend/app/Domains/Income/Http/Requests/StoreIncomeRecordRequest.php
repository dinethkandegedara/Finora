<?php

declare(strict_types=1);

namespace App\Domains\Income\Http\Requests;

use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Income\Enums\DeductionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIncomeRecordRequest extends FormRequest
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
            'income_source_id' => [
                'required',
                'integer',
                Rule::exists('income_sources', 'id')->where('user_id', $userId),
            ],
            'financial_account_id' => [
                'required',
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $userId),
            ],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('user_id', $userId)
                    ->where('domain_type', CategoryDomainType::INCOME->value),
            ],
            'received_date' => ['required', 'date_format:Y-m-d'],
            'pay_period_start' => ['nullable', 'date_format:Y-m-d'],
            'pay_period_end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:pay_period_start'],
            'gross_amount' => ['required', 'numeric', 'min:0.0001'],
            'fx_rate_override' => ['nullable', 'numeric', 'min:0.0000000001'],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'tag_ids' => ['sometimes', 'array'],
            'tag_ids.*' => ['integer', Rule::exists('tags', 'id')->where('user_id', $userId)],
            'deductions' => ['sometimes', 'array'],
            'deductions.*.deduction_type' => ['required', 'string', Rule::in(DeductionType::values())],
            'deductions.*.label' => ['required', 'string', 'max:100'],
            'deductions.*.amount' => ['required', 'numeric', 'min:0.0001'],
            'deductions.*.expense_category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('user_id', $userId)
                    ->where('domain_type', CategoryDomainType::EXPENSE->value),
            ],
            'deductions.*.destination_account_id' => [
                'nullable',
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $userId),
            ],
        ];
    }
}
