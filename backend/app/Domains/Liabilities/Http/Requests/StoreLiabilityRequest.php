<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Http\Requests;

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Enums\CompoundingFrequency;
use App\Domains\Liabilities\Enums\DayCountBasis;
use App\Domains\Liabilities\Enums\InterestConvention;
use App\Domains\Liabilities\Enums\LiabilityType;
use App\Domains\Liabilities\Enums\PaymentFrequency;
use App\Domains\Liabilities\Enums\PrepaymentMode;
use App\Domains\Liabilities\Enums\RatePeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLiabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'name' => ['required', 'string', 'max:140'],
            'liability_type' => ['required', 'string', Rule::in(LiabilityType::values())],
            'lender_name' => ['nullable', 'string', 'max:140'],
            'account_reference' => ['nullable', 'string', 'max:80'],
            'currency_code' => ['sometimes', 'string', 'size:3', 'exists:currencies,code'],
            'principal_original' => ['required', 'numeric', 'gt:0'],
            'interest_convention' => ['required', 'string', Rule::in(InterestConvention::values())],
            'day_count_basis' => ['sometimes', 'string', Rule::in(DayCountBasis::values())],
            'compounding_frequency' => ['sometimes', 'string', Rule::in(CompoundingFrequency::values())],
            'interest_rate' => ['required', 'numeric', 'min:0', 'max:500'],
            'rate_period' => ['sometimes', 'string', Rule::in(RatePeriod::values())],
            'payment_frequency' => ['sometimes', 'string', Rule::in(PaymentFrequency::values())],
            'term_periods' => ['nullable', 'integer', 'min:1', 'max:600'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'first_payment_date' => ['nullable', 'date_format:Y-m-d'],
            'maturity_date' => ['nullable', 'date_format:Y-m-d'],
            'prepayment_mode' => ['sometimes', 'string', Rule::in(PrepaymentMode::values())],
            'custom_rule_config' => ['nullable', 'array'],
            'is_existing_liability' => ['sometimes', 'boolean'],
            'disbursement_account_id' => [
                'nullable',
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $user->id),
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
