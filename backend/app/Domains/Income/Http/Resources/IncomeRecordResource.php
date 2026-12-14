<?php

declare(strict_types=1);

namespace App\Domains\Income\Http\Resources;

use App\Domains\Income\Models\IncomeDeduction;
use App\Domains\Income\Models\IncomeRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin IncomeRecord
 */
class IncomeRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'income_source_id' => $this->income_source_id,
            'income_source' => $this->relationLoaded('incomeSource')
                ? [
                    'id' => $this->incomeSource->id,
                    'name' => $this->incomeSource->name,
                    'income_type' => $this->incomeSource->income_type->value,
                    'stability_type' => $this->incomeSource->stability_type->value,
                    'payer_name' => $this->incomeSource->payer_name,
                ]
                : null,
            'transaction_id' => $this->transaction_id,
            'transaction_status' => $this->relationLoaded('transaction') ? $this->transaction->status->value : null,
            'journal_entry_id' => $this->relationLoaded('transaction') ? $this->transaction->journal_entry_id : null,
            'financial_account' => $this->relationLoaded('transaction') && $this->transaction->relationLoaded('financialAccount')
                ? [
                    'id' => $this->transaction->financialAccount->id,
                    'name' => $this->transaction->financialAccount->name,
                    'currency_code' => $this->transaction->financialAccount->currency_code,
                ]
                : null,
            'expected_income_id' => array_key_exists('expected_income_id', $this->resource->getAttributes())
                ? $this->expected_income_id
                : null,
            'received_date' => $this->received_date->toDateString(),
            'pay_period_start' => $this->pay_period_start?->toDateString(),
            'pay_period_end' => $this->pay_period_end?->toDateString(),
            'currency_code' => $this->currency_code,
            'gross_amount' => $this->gross_amount,
            'total_deductions_amount' => $this->total_deductions_amount,
            'net_amount' => $this->net_amount,
            'base_gross_amount' => $this->base_gross_amount,
            'base_net_amount' => $this->base_net_amount,
            'reference_number' => $this->reference_number,
            'notes' => $this->notes,
            'deductions' => $this->relationLoaded('deductions')
                ? $this->deductions->map(static fn (IncomeDeduction $d): array => [
                    'id' => $d->id,
                    'deduction_type' => $d->deduction_type->value,
                    'label' => $d->label,
                    'amount' => $d->amount,
                    'base_amount' => $d->base_amount,
                    'expense_category_id' => $d->expense_category_id,
                    'destination_account_id' => $d->destination_account_id,
                ])->values()->all()
                : [],
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
