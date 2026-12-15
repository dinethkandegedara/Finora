<?php

declare(strict_types=1);

namespace App\Domains\Assets\Http\Requests;

use App\Domains\Assets\Enums\AssetType;
use App\Domains\Assets\Enums\DepreciationMethod;
use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAssetRequest extends FormRequest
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
            'asset_type' => ['required', 'string', Rule::in(AssetType::values())],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('user_id', $user->id)],
            'linked_financial_account_id' => ['nullable', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'currency_code' => ['sometimes', 'string', 'size:3', 'exists:currencies,code'],
            'acquisition_date' => ['required', 'date_format:Y-m-d'],
            'acquisition_cost' => ['required', 'numeric', 'min:0'],
            'ownership_percentage' => ['sometimes', 'numeric', 'gt:0', 'lte:100'],
            'depreciation_method' => ['sometimes', 'string', Rule::in(DepreciationMethod::values())],
            'useful_life_months' => ['nullable', 'integer', 'min:1', 'max:1200'],
            'salvage_value' => ['sometimes', 'numeric', 'min:0'],
            'is_liquid' => ['sometimes', 'boolean'],
            'acquisition_mode' => ['sometimes', 'string', Rule::in(['existing_owned', 'cash_purchase', 'financed_purchase'])],
            'payment_account_id' => ['nullable', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'linked_liability_id' => ['nullable', 'integer', Rule::exists('liabilities', 'id')->where('user_id', $user->id)],
            'down_payment_amount' => ['sometimes', 'numeric', 'min:0'],
            'metadata' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
