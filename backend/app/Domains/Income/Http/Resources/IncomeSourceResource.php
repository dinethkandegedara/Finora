<?php

declare(strict_types=1);

namespace App\Domains\Income\Http\Resources;

use App\Domains\Income\Models\IncomeSource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin IncomeSource
 */
class IncomeSourceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'income_type' => $this->income_type->value,
            'stability_type' => $this->stability_type->value,
            'pay_cadence' => $this->pay_cadence->value,
            'payer_name' => $this->payer_name,
            'default_currency_code' => $this->default_currency_code,
            'default_financial_account_id' => $this->default_financial_account_id,
            'default_financial_account' => $this->relationLoaded('defaultFinancialAccount') && $this->defaultFinancialAccount !== null
                ? [
                    'id' => $this->defaultFinancialAccount->id,
                    'name' => $this->defaultFinancialAccount->name,
                    'currency_code' => $this->defaultFinancialAccount->currency_code,
                ]
                : null,
            'default_category_id' => $this->default_category_id,
            'default_category' => $this->relationLoaded('defaultCategory') && $this->defaultCategory !== null
                ? [
                    'id' => $this->defaultCategory->id,
                    'name' => $this->defaultCategory->name,
                    'icon_key' => $this->defaultCategory->icon_key,
                    'color_token' => $this->defaultCategory->color_token,
                ]
                : null,
            'expected_gross_amount' => $this->expected_gross_amount,
            'expected_net_amount' => $this->expected_net_amount,
            'expected_pay_day' => $this->expected_pay_day,
            'default_deductions_json' => $this->default_deductions_json ?? [],
            'is_active' => $this->is_active,
            'notes' => $this->notes,
            'records_count' => $this->records_count ?? null,
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
