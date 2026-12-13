<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Http\Resources;

use App\Domains\Ledger\Models\JournalEntry;
use App\Domains\Ledger\Models\JournalLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JournalEntry
 */
class JournalEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $totalDebitBase = BigDecimal::zero();
        $totalCreditBase = BigDecimal::zero();

        $lines = $this->whenLoaded('lines', function () use (&$totalDebitBase, &$totalCreditBase): array {
            return $this->lines->map(static function (JournalLine $line) use (&$totalDebitBase, &$totalCreditBase): array {
                $totalDebitBase = $totalDebitBase->plus(BigDecimal::of($line->debit_base_amount));
                $totalCreditBase = $totalCreditBase->plus(BigDecimal::of($line->credit_base_amount));

                return [
                    'id' => $line->id,
                    'line_order' => $line->line_order,
                    'ledger_account_id' => $line->ledger_account_id,
                    'ledger_account' => $line->relationLoaded('ledgerAccount') ? [
                        'id' => $line->ledgerAccount->id,
                        'code' => $line->ledgerAccount->code,
                        'name' => $line->ledgerAccount->name,
                        'account_type' => $line->ledgerAccount->account_type->value,
                    ] : null,
                    'currency_code' => $line->currency_code,
                    'debit_native_amount' => $line->debit_native_amount,
                    'credit_native_amount' => $line->credit_native_amount,
                    'fx_rate_to_base' => $line->fx_rate_to_base,
                    'debit_base_amount' => $line->debit_base_amount,
                    'credit_base_amount' => $line->credit_base_amount,
                    'memo' => $line->memo,
                ];
            })->values()->all();
        });

        return [
            'id' => $this->id,
            'entry_number' => $this->entry_number,
            'entry_date' => $this->entry_date,
            'description' => $this->description,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'status' => $this->status->value,
            'reversal_of_entry_id' => $this->reversal_of_entry_id,
            'reversed_by_entry_id' => $this->reversed_by_entry_id,
            'posted_at' => $this->posted_at->toIso8601String(),
            'lines' => $lines,
            'totals' => [
                'debit_base' => (string) $totalDebitBase->toScale(4, RoundingMode::HalfUp),
                'credit_base' => (string) $totalCreditBase->toScale(4, RoundingMode::HalfUp),
            ],
        ];
    }
}
