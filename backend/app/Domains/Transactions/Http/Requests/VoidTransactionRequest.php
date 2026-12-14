<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VoidTransactionRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'confirm_reconciled_override' => ['sometimes', 'boolean'],
        ];
    }
}
