<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAccountTransferRequest extends FormRequest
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
        return [
            'from_account_id' => ['required', 'integer', 'min:1'],
            'to_account_id' => ['required', 'integer', 'min:1', 'different:from_account_id'],
            'source_amount' => ['required', 'string', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'destination_amount' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'fx_rate' => ['nullable', 'string', 'regex:/^\d{1,14}(\.\d{1,10})?$/'],
            'fee_amount' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:255'],
            'memo' => ['nullable', 'string', 'max:255'],
        ];
    }
}
