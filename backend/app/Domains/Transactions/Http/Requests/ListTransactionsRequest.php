<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Http\Requests;

use App\Domains\Transactions\Enums\TransactionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListTransactionsRequest extends FormRequest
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
        $types = array_map(fn (TransactionType $t): string => $t->value, TransactionType::cases());

        return [
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'account_ids' => ['nullable', 'array'],
            'account_ids.*' => ['integer', 'min:1'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'min:1'],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['integer', 'min:1'],
            'types' => ['nullable', 'array'],
            'types.*' => ['string', Rule::in($types)],
            'status' => ['nullable', 'string', 'in:posted,voided,all'],
            'amount_min' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'amount_max' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'is_reconciled' => ['nullable', 'boolean'],
            'is_split' => ['nullable', 'boolean'],
            'currency_code' => ['nullable', 'string', 'size:3'],
            'import_batch_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:160'],
            'sort_by' => ['nullable', 'string', 'in:transaction_date,amount,created_at'],
            'sort_dir' => ['nullable', 'string', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
