<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Http\Requests;

use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RenewGoldPawnRequest extends FormRequest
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
            'financial_account_id' => [
                'required',
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $user->id),
            ],
            'renewal_date' => ['required', 'date_format:Y-m-d'],
            'new_ticket_number' => ['nullable', 'string', 'max:80'],
            'new_maturity_date' => ['required', 'date_format:Y-m-d', 'after:renewal_date'],
            'new_renewal_due_date' => ['nullable', 'date_format:Y-m-d'],
            'interest_paid' => ['nullable', 'numeric', 'min:0'],
            'principal_reduced' => ['sometimes', 'numeric', 'min:0'],
            'renewal_fee_paid' => ['sometimes', 'numeric', 'min:0'],
            'receipt_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
