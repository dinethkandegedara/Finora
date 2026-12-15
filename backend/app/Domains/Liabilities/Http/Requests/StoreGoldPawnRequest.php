<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Http\Requests;

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Enums\DayCountBasis;
use App\Domains\Liabilities\Enums\InterestConvention;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGoldPawnRequest extends FormRequest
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
            'name' => ['nullable', 'string', 'max:140'],
            'lender_name' => ['required', 'string', 'max:140'],
            'branch_name' => ['nullable', 'string', 'max:140'],
            'ticket_number' => ['required', 'string', 'max:80'],
            'currency_code' => ['sometimes', 'string', 'size:3', 'exists:currencies,code'],
            'principal_amount' => ['required', 'numeric', 'gt:0'],
            'interest_rate' => ['required', 'numeric', 'min:0', 'max:500'],
            'interest_convention' => ['sometimes', 'string', Rule::in(InterestConvention::values())],
            'day_count_basis' => ['sometimes', 'string', Rule::in(DayCountBasis::values())],
            'pawn_date' => ['required', 'date_format:Y-m-d'],
            'renewal_due_date' => ['nullable', 'date_format:Y-m-d'],
            'maturity_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:pawn_date'],
            'assessed_gold_value' => ['nullable', 'numeric', 'min:0'],
            'minimum_interest_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'ticket_fee' => ['nullable', 'numeric', 'min:0'],
            'custom_rule_config' => ['nullable', 'array'],
            'is_existing_pawn' => ['sometimes', 'boolean'],
            'disbursement_account_id' => [
                'nullable',
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $user->id),
            ],
            'receipt_reference' => ['nullable', 'string', 'max:120'],
            'linked_asset_id' => ['nullable', 'integer', Rule::exists('assets', 'id')->where('user_id', $user->id)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_description' => ['required', 'string', 'max:180'],
            'items.*.quantity' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'items.*.karat_purity' => ['required', 'numeric', 'gt:0', 'lte:24'],
            'items.*.gross_weight_grams' => ['required', 'numeric', 'gt:0'],
            'items.*.stone_deduction_grams' => ['sometimes', 'numeric', 'min:0'],
            'items.*.assessed_value' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
