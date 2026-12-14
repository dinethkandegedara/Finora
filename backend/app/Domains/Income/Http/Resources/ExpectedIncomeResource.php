<?php

declare(strict_types=1);

namespace App\Domains\Income\Http\Resources;

use App\Domains\Income\Enums\ExpectedIncomeStatus;
use App\Domains\Income\Models\ExpectedIncome;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ExpectedIncome
 */
class ExpectedIncomeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $effective = $this->effectiveStatus();
        $expectedNet = BigDecimal::of($this->expected_net_amount);
        $receivedNet = BigDecimal::of($this->received_net_amount);
        $variance = $receivedNet->minus($expectedNet)->toScale(4, RoundingMode::HalfEven)->__toString();

        $progressPercent = $expectedNet->isPositive()
            ? min(100, (int) round((float) $receivedNet->dividedBy($expectedNet, 4, RoundingMode::HalfEven)->multipliedBy(100)->__toString()))
            : 0;

        return [
            'id' => $this->id,
            'income_source_id' => $this->income_source_id,
            'income_source' => $this->relationLoaded('incomeSource')
                ? [
                    'id' => $this->incomeSource->id,
                    'name' => $this->incomeSource->name,
                    'income_type' => $this->incomeSource->income_type->value,
                    'default_financial_account_id' => $this->incomeSource->default_financial_account_id,
                    'default_category_id' => $this->incomeSource->default_category_id,
                ]
                : null,
            'title' => $this->title,
            'expected_date' => $this->expected_date->toDateString(),
            'currency_code' => $this->currency_code,
            'expected_gross_amount' => $this->expected_gross_amount,
            'expected_net_amount' => $this->expected_net_amount,
            'received_net_amount' => $this->received_net_amount,
            'variance_net_amount' => $variance,
            'progress_percent' => $progressPercent,
            'probability_percent' => $this->probability_percent,
            'status' => $this->status->value,
            'effective_status' => $effective->value,
            'is_overdue' => $effective === ExpectedIncomeStatus::OVERDUE,
            'notes' => $this->notes,
            'matched_records_count' => $this->relationLoaded('incomeRecords') ? $this->incomeRecords->count() : null,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
