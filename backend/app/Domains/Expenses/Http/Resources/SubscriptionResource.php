<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Http\Resources;

use App\Domains\Expenses\Models\Subscription;
use App\Domains\Expenses\Services\SubscriptionService;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Subscription
 */
class SubscriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $service = app(SubscriptionService::class);
        $priceHiked = $this->previous_amount !== null
            && BigDecimal::of($this->amount)->isGreaterThan(BigDecimal::of($this->previous_amount));

        return [
            'id' => $this->id,
            'name' => $this->name,
            'merchant_id' => $this->merchant_id,
            'merchant' => $this->relationLoaded('merchant') && $this->merchant !== null
                ? ['id' => $this->merchant->id, 'name' => $this->merchant->name]
                : null,
            'category_id' => $this->category_id,
            'category' => $this->relationLoaded('category')
                ? [
                    'id' => $this->category->id,
                    'name' => $this->category->name,
                    'icon_key' => $this->category->icon_key,
                    'color_token' => $this->category->color_token,
                ]
                : null,
            'financial_account_id' => $this->financial_account_id,
            'financial_account' => $this->relationLoaded('financialAccount') && $this->financialAccount !== null
                ? [
                    'id' => $this->financialAccount->id,
                    'name' => $this->financialAccount->name,
                    'currency_code' => $this->financialAccount->currency_code,
                ]
                : null,
            'billing_cycle' => $this->billing_cycle->value,
            'amount' => $this->amount,
            'previous_amount' => $this->previous_amount,
            'price_hiked' => $priceHiked,
            'monthly_equivalent' => $service->monthlyEquivalentNative($this->resource),
            'annual_equivalent' => $service->annualEquivalentNative($this->resource),
            'currency_code' => $this->currency_code,
            'start_date' => $this->start_date->toDateString(),
            'next_billing_date' => $this->next_billing_date->toDateString(),
            'trial_ends_at' => $this->trial_ends_at?->toDateString(),
            'cancel_reminder_days' => $this->cancel_reminder_days,
            'status' => $this->status->value,
            'auto_renew' => $this->auto_renew,
            'notes' => $this->notes,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
