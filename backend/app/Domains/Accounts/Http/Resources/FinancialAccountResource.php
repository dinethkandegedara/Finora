<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Http\Resources;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Accounts\Services\AccountMetricsService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Models\JournalLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FinancialAccount
 */
class FinancialAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $hasLedgerEntries = JournalLine::query()
            ->withoutTenantScope()
            ->where('ledger_account_id', $this->ledger_account_id)
            ->exists();

        $metrics = [];
        $user = $request->user();
        if ($user instanceof User) {
            $metrics = app(AccountMetricsService::class)->computeMetrics($user, $this->resource);
        }

        return [
            'id' => $this->id,
            'ledger_account_id' => $this->ledger_account_id,
            'name' => $this->name,
            'account_type' => $this->account_type->value,
            'account_type_label' => $this->account_type->label(),
            'currency_code' => $this->currency_code,
            'institution_name' => $this->institution_name,
            'account_number_masked' => $this->account_number_masked,
            'opening_balance' => $this->opening_balance,
            'opening_balance_date' => $this->opening_balance_date,
            'current_balance' => $this->current_balance,
            'include_in_net_worth' => $this->include_in_net_worth,
            'include_in_budget_pool' => $this->include_in_budget_pool,
            'is_liquid' => $this->is_liquid,
            'metadata' => $this->metadata,
            'metrics' => $metrics,
            'color_token' => $this->color_token,
            'icon_key' => $this->icon_key,
            'sort_order' => $this->sort_order,
            'is_archived' => $this->is_archived,
            'archived_at' => $this->archived_at?->toIso8601String(),
            'has_ledger_entries' => $hasLedgerEntries,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
