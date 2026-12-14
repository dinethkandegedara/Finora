<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Http\Requests;

use App\Domains\Transactions\Enums\TransactionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $userId = (int) $this->user()?->id;
        $types = array_map(fn (TransactionType $t): string => $t->value, TransactionType::cases());

        return [
            'transaction_type' => ['required', 'string', Rule::in($types)],
            'financial_account_id' => ['required', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $userId)],
            'counter_account_id' => ['nullable', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $userId)],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('user_id', $userId)],
            'parent_transaction_id' => ['nullable', 'integer', Rule::exists('transactions', 'id')->where('user_id', $userId)],
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'string', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'description' => ['required', 'string', 'max:255'],
            'payee' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'fx_rate_override' => ['nullable', 'string', 'regex:/^\d{1,14}(\.\d{1,10})?$/'],
            'destination_amount' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'fee_amount' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'adjustment_direction' => ['nullable', 'string', 'in:increase,decrease'],
            'is_split' => ['sometimes', 'boolean'],
            'splits' => ['sometimes', 'array'],
            'splits.*.category_id' => ['required_with:splits', 'integer', Rule::exists('categories', 'id')->where('user_id', $userId)],
            'splits.*.amount' => ['required_with:splits', 'string', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'splits.*.memo' => ['nullable', 'string', 'max:255'],
            'splits.*.tag_ids' => ['sometimes', 'array'],
            'splits.*.tag_ids.*' => ['integer', Rule::exists('tags', 'id')->where('user_id', $userId)],
            'tag_ids' => ['sometimes', 'array'],
            'tag_ids.*' => ['integer', Rule::exists('tags', 'id')->where('user_id', $userId)],
            'auto_categorize' => ['sometimes', 'boolean'],
        ];
    }
}
