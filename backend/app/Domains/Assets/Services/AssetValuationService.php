<?php

declare(strict_types=1);

namespace App\Domains\Assets\Services;

use App\Domains\Assets\Enums\DepreciationMethod;
use App\Domains\Assets\Enums\ValuationMethod;
use App\Domains\Assets\Models\Asset;
use App\Domains\Assets\Models\AssetValuation;
use App\Domains\Identity\Models\User;
use App\Shared\Services\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AssetValuationService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function recordValuation(
        User $user,
        Asset $asset,
        string $valuationDate,
        string $valuedAmount,
        ?string $notes = null,
        ValuationMethod $method = ValuationMethod::MANUAL,
    ): AssetValuation {
        return DB::transaction(function () use ($user, $asset, $valuationDate, $valuedAmount, $notes, $method): AssetValuation {
            $amount = BigDecimal::of($valuedAmount)->toScale(4, RoundingMode::HalfUp);

            $valuation = AssetValuation::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'asset_id' => $asset->id,
                'valuation_date' => $valuationDate,
                'valued_amount' => $amount->__toString(),
                'valuation_method' => $method,
                'notes' => $notes,
            ]);

            // Non-destructive temporal rule: backdated appraisal NEVER overwrites a newer current_valuation!
            if ($valuationDate >= $asset->last_valued_at->toDateString()) {
                $asset->update([
                    'current_valuation' => $amount->__toString(),
                    'last_valued_at' => $valuationDate,
                ]);
            }

            $this->auditLogger->record(
                eventType: 'asset.valuation_recorded',
                userId: $user->id,
                auditableType: Asset::class,
                auditableId: $asset->id,
                newValues: [
                    'valuation_date' => $valuationDate,
                    'valued_amount' => $amount->__toString(),
                    'valuation_method' => $method->value,
                ],
            );

            return $valuation;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function listValuations(Asset $asset): array
    {
        $rows = AssetValuation::query()
            ->withoutTenantScope()
            ->where('asset_id', $asset->id)
            ->orderBy('valuation_date')
            ->orderBy('id')
            ->get();

        $acq = BigDecimal::of($asset->acquisition_cost)->toScale(4, RoundingMode::HalfUp);
        $cur = BigDecimal::of($asset->current_valuation)->toScale(4, RoundingMode::HalfUp);
        $unrealized = $cur->minus($acq)->toScale(4, RoundingMode::HalfUp);
        $pctChange = $acq->isPositive()
            ? $unrealized->dividedBy($acq, 6, RoundingMode::HalfUp)->multipliedBy('100')->toScale(2, RoundingMode::HalfUp)->__toString()
            : '0.00';

        return [
            'asset_id' => $asset->id,
            'currency_code' => $asset->currency_code,
            'acquisition_cost' => $acq->__toString(),
            'current_valuation' => $cur->__toString(),
            'unrealized_gain_loss' => $unrealized->__toString(),
            'percent_change' => $pctChange,
            'valuations' => $rows->map(static fn (AssetValuation $v): array => [
                'id' => $v->id,
                'valuation_date' => $v->valuation_date->toDateString(),
                'valued_amount' => $v->valued_amount,
                'valuation_method' => $v->valuation_method->value,
                'notes' => $v->notes,
            ])->values()->all(),
        ];
    }

    public function calculateDepreciatedValueAsOf(Asset $asset, string $asOfDate): string
    {
        $acq = BigDecimal::of($asset->acquisition_cost)->toScale(4, RoundingMode::HalfUp);
        $salvage = BigDecimal::of($asset->salvage_value)->toScale(4, RoundingMode::HalfUp);
        $lifeMonths = $asset->useful_life_months;

        if ($asset->depreciation_method === DepreciationMethod::NONE || $lifeMonths === null || $lifeMonths <= 0) {
            return $acq->__toString();
        }

        $start = $asset->acquisition_date->copy()->startOfDay();
        $target = Carbon::parse($asOfDate)->startOfDay();
        if ($target->lte($start)) {
            return $acq->__toString();
        }

        $monthsElapsed = (int) (($target->year - $start->year) * 12 + ($target->month - $start->month));
        if ($monthsElapsed <= 0) {
            return $acq->__toString();
        }

        if ($asset->depreciation_method === DepreciationMethod::STRAIGHT_LINE) {
            $depreciable = $acq->minus($salvage);
            if (! $depreciable->isPositive()) {
                return $salvage->__toString();
            }
            $monthlyDep = $depreciable->dividedBy((string) $lifeMonths, 8, RoundingMode::HalfUp);
            $val = $acq->minus($monthlyDep->multipliedBy((string) $monthsElapsed))->toScale(4, RoundingMode::HalfUp);

            return $val->isLessThan($salvage) ? $salvage->__toString() : $val->__toString();
        }

        // Declining balance (double-declining monthly factor = 2 / useful_life_months), floored at salvage_value
        $monthlyRate = BigDecimal::of('2')->dividedBy((string) $lifeMonths, 10, RoundingMode::HalfUp);
        if ($monthlyRate->isGreaterThanOrEqualTo(BigDecimal::one())) {
            return $salvage->__toString();
        }
        $retention = BigDecimal::one()->minus($monthlyRate);
        $val = $acq->multipliedBy($retention->power(min($monthsElapsed, 1200)))->toScale(4, RoundingMode::HalfUp);

        return $val->isLessThan($salvage) ? $salvage->__toString() : $val->__toString();
    }

    /**
     * @return list<array{month_offset: int, date: string, book_value: string}>
     */
    public function depreciationSchedule(Asset $asset): array
    {
        $lifeMonths = $asset->useful_life_months ?? 0;
        if ($asset->depreciation_method === DepreciationMethod::NONE || $lifeMonths <= 0) {
            return [];
        }

        $rows = [];
        $step = $lifeMonths > 60 ? 12 : 6;
        for ($m = $step; $m <= $lifeMonths; $m += $step) {
            $date = $asset->acquisition_date->copy()->addMonthsNoOverflow($m)->toDateString();
            $rows[] = [
                'month_offset' => $m,
                'date' => $date,
                'book_value' => $this->calculateDepreciatedValueAsOf($asset, $date),
            ];
        }
        if ($rows === [] || $rows[count($rows) - 1]['month_offset'] !== $lifeMonths) {
            $date = $asset->acquisition_date->copy()->addMonthsNoOverflow($lifeMonths)->toDateString();
            $rows[] = [
                'month_offset' => $lifeMonths,
                'date' => $date,
                'book_value' => $this->calculateDepreciatedValueAsOf($asset, $date),
            ];
        }

        return $rows;
    }

    public function resolveValuationAsOf(Asset $asset, string $asOfDate): string
    {
        if ($asOfDate < $asset->acquisition_date->toDateString()) {
            return '0.0000';
        }
        if ($asset->disposed_at !== null && $asOfDate >= $asset->disposed_at->toDateString()) {
            return '0.0000';
        }

        /** @var AssetValuation|null $latest */
        $latest = AssetValuation::query()
            ->withoutTenantScope()
            ->where('asset_id', $asset->id)
            ->whereDate('valuation_date', '<=', $asOfDate)
            ->orderByDesc('valuation_date')
            ->orderByDesc('id')
            ->first();

        if ($latest !== null) {
            return $latest->valued_amount;
        }

        if ($asset->depreciation_method !== DepreciationMethod::NONE) {
            return $this->calculateDepreciatedValueAsOf($asset, $asOfDate);
        }

        return $asset->acquisition_cost;
    }
}
