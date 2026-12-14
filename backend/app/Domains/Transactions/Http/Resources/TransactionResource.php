<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Http\Resources;

use App\Domains\Transactions\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Transaction
 */
class TransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'journal_entry_id' => $this->journal_entry_id,
            'financial_account_id' => $this->financial_account_id,
            'financial_account' => $this->relationLoaded('financialAccount') ? [
                'id' => $this->financialAccount->id,
                'name' => $this->financialAccount->name,
                'account_type' => $this->financialAccount->account_type->value,
                'currency_code' => $this->financialAccount->currency_code,
            ] : null,
            'counter_account_id' => $this->counter_account_id,
            'counter_account' => $this->relationLoaded('counterAccount') && $this->counterAccount !== null ? [
                'id' => $this->counterAccount->id,
                'name' => $this->counterAccount->name,
                'account_type' => $this->counterAccount->account_type->value,
                'currency_code' => $this->counterAccount->currency_code,
            ] : null,
            'category_id' => $this->category_id,
            'category' => $this->relationLoaded('category') && $this->category !== null ? [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'domain_type' => $this->category->domain_type->value,
                'icon_key' => $this->category->icon_key,
                'color_token' => $this->category->color_token,
            ] : null,
            'parent_transaction_id' => $this->parent_transaction_id,
            'transaction_type' => $this->transaction_type->value,
            'status' => $this->status->value,
            'transaction_date' => $this->transaction_date->toDateString(),
            'currency_code' => $this->currency_code,
            'amount' => $this->amount,
            'base_currency_code' => $this->base_currency_code,
            'fx_rate_to_base' => $this->fx_rate_to_base,
            'base_amount' => $this->base_amount,
            'payee' => $this->payee,
            'description' => $this->description,
            'notes' => $this->notes,
            'reference_number' => $this->reference_number,
            'is_split' => $this->is_split,
            'is_reconciled' => $this->is_reconciled,
            'import_batch_id' => $this->import_batch_id,
            'source_module' => $this->source_module,
            'source_record_id' => $this->source_record_id,
            'voided_at' => $this->voided_at?->toIso8601String(),
            'void_reason' => $this->void_reason,
            'tags' => $this->relationLoaded('tags')
                ? $this->tags->map(fn ($t): array => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'tag_kind' => $t->tag_kind,
                    'color_token' => $t->color_token,
                ])->values()->all()
                : [],
            'splits' => $this->relationLoaded('splits')
                ? TransactionSplitResource::collection($this->splits)->resolve($request)
                : [],
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
