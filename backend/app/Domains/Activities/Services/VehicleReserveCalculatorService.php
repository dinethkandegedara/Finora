<?php

declare(strict_types=1);

namespace App\Domains\Activities\Services;

use App\Domains\Activities\Models\Vehicle;
use App\Domains\Activities\Models\VehicleComponentRule;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class VehicleReserveCalculatorService
{
    /**
     * Compute deterministic per-kilometre maintenance reserve and monthly depreciation allocation.
     *
     * @return array<string, mixed>
     */
    public function calculate(Vehicle $vehicle): array
    {
        $rules = VehicleComponentRule::query()
            ->where('vehicle_id', $vehicle->id)
            ->orderBy('component_type')
            ->get();

        $totalReservePerKm = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $breakdown = [];

        foreach ($rules as $rule) {
            if ($rule->interval_km === null) {
                continue;
            }
            $interval = BigDecimal::of($rule->interval_km);
            if (! $interval->isPositive()) {
                continue;
            }
            $cost = BigDecimal::of($rule->estimated_replacement_cost);
            $perKm = $cost->dividedBy($interval, 4, RoundingMode::HalfUp);
            $totalReservePerKm = $totalReservePerKm->plus($perKm);

            $breakdown[] = [
                'component_type' => $rule->component_type,
                'interval_km' => $rule->interval_km,
                'estimated_replacement_cost' => $rule->estimated_replacement_cost,
                'reserve_per_km' => $perKm->__toString(),
            ];
        }

        $monthlyDepreciation = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $asset = $vehicle->linkedAsset;
        if ($asset !== null && $asset->useful_life_months !== null && $asset->useful_life_months > 0) {
            $depreciable = BigDecimal::of($asset->acquisition_cost)
                ->minus(BigDecimal::of($asset->salvage_value));
            if ($depreciable->isPositive()) {
                $monthlyDepreciation = $depreciable->dividedBy($asset->useful_life_months, 4, RoundingMode::HalfUp);
            }
        }

        return [
            'vehicle_id' => $vehicle->id,
            'currency_code' => $vehicle->currency_code,
            'maintenance_reserve_per_km' => $totalReservePerKm->toScale(4, RoundingMode::HalfUp)->__toString(),
            'recommended_reserve_per_1000km' => $totalReservePerKm->multipliedBy(1000)->toScale(4, RoundingMode::HalfUp)->__toString(),
            'monthly_depreciation' => $monthlyDepreciation->toScale(4, RoundingMode::HalfUp)->__toString(),
            'component_breakdown' => $breakdown,
        ];
    }
}
