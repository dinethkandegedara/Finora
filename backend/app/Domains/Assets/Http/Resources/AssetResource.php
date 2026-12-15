<?php

declare(strict_types=1);

namespace App\Domains\Assets\Http\Resources;

use App\Domains\Assets\Models\Asset;
use App\Domains\Assets\Models\AssetValuation;
use App\Domains\Liabilities\Models\Liability;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class AssetResource
{
    /** @return array<string, mixed> */
    public static function serialize(Asset $a, bool $withDetails = false): array
    {
        $ownedValuation = BigDecimal::of($a->current_valuation)
            ->multipliedBy($a->ownership_percentage)
            ->dividedBy('100', 4, RoundingMode::HalfUp);
        $unrealized = BigDecimal::of($a->current_valuation)
            ->minus($a->acquisition_cost)
            ->toScale(4, RoundingMode::HalfUp);

        $data = [
            'id' => $a->id,
            'ledger_account_id' => $a->ledger_account_id,
            'category_id' => $a->category_id,
            'linked_financial_account_id' => $a->linked_financial_account_id,
            'name' => $a->name,
            'asset_type' => $a->asset_type->value,
            'currency_code' => $a->currency_code,
            'acquisition_date' => $a->acquisition_date->toDateString(),
            'acquisition_cost' => $a->acquisition_cost,
            'current_valuation' => $a->current_valuation,
            'owned_valuation' => $ownedValuation->__toString(),
            'unrealized_gain_loss' => $unrealized->__toString(),
            'last_valued_at' => $a->last_valued_at->toDateString(),
            'ownership_percentage' => $a->ownership_percentage,
            'depreciation_method' => $a->depreciation_method->value,
            'useful_life_months' => $a->useful_life_months,
            'salvage_value' => $a->salvage_value,
            'is_liquid' => $a->is_liquid,
            'pledge_status' => $a->pledge_status->value,
            'status' => $a->status->value,
            'disposed_at' => $a->disposed_at?->toDateString(),
            'metadata' => $a->metadata,
            'notes' => $a->notes,
        ];

        if ($withDetails) {
            $data['valuations'] = $a->valuations->sortByDesc('valuation_date')->map(static fn (AssetValuation $v): array => [
                'id' => $v->id,
                'valuation_date' => $v->valuation_date->toDateString(),
                'valued_amount' => $v->valued_amount,
                'valuation_method' => $v->valuation_method->value,
                'notes' => $v->notes,
            ])->values()->all();

            $data['linked_liabilities'] = $a->linkedLiabilities->map(static fn (Liability $l): array => [
                'id' => $l->id,
                'name' => $l->name,
                'liability_type' => $l->liability_type->value,
                'principal_outstanding' => $l->principal_outstanding,
                'status' => $l->status->value,
            ])->values()->all();

            $holding = $a->investmentHolding;
            $data['investment_holding'] = $holding !== null ? [
                'id' => $holding->id,
                'ticker_symbol' => $holding->ticker_symbol,
                'exchange_name' => $holding->exchange_name,
                'cost_basis_method' => $holding->cost_basis_method->value,
                'total_quantity' => $holding->total_quantity,
                'average_unit_cost' => $holding->average_unit_cost,
                'latest_unit_price' => $holding->latest_unit_price,
            ] : null;
        }

        return $data;
    }
}
