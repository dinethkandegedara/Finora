<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Http\Resources;

use App\Domains\Accounts\Models\AccountReconciliation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AccountReconciliation
 */
class AccountReconciliationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'financial_account_id' => $this->financial_account_id,
            'statement_date' => $this->statement_date->toDateString(),
            'statement_balance' => $this->statement_balance,
            'starting_cleared_balance' => $this->starting_cleared_balance,
            'cleared_balance' => $this->cleared_balance,
            'discrepancy' => $this->discrepancy,
            'status' => $this->status->value,
            'adjustment_journal_entry_id' => $this->adjustment_journal_entry_id,
            'notes' => $this->notes,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
