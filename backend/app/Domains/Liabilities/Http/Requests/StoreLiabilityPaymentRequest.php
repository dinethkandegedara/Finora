<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Http\Requests;

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Enums\PaymentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLiabilityPaymentRequest extends FormRequest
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
            'liability_schedule_id' => [
                'nullable',
                'integer',
                Rule::exists('liability_schedules', 'id')->where('user_id', $user->id),
            ],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'payment_type' => ['sometimes', 'string', Rule::in(PaymentType::values())],
            'total_paid' => ['required', 'numeric', 'gt:0'],
            'principal_component' => ['sometimes', 'numeric', 'min:0'],
            'interest_component' => ['sometimes', 'numeric', 'min:0'],
            'fee_component' => ['sometimes', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
