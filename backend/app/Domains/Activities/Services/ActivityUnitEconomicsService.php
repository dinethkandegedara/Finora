<?php

declare(strict_types=1);

namespace App\Domains\Activities\Services;

use App\Domains\Activities\Models\ActivitySummary;
use App\Domains\Activities\Models\IncomeActivity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class ActivityUnitEconomicsService
{
    /**
     * Compute unit-economics profitability metrics for an income activity.
     *
     * @return array<string, mixed>
     */
    public function analyze(IncomeActivity $activity): array
    {
        $summaries = ActivitySummary::query()
            ->where('income_activity_id', $activity->id)
            ->get();

        $gross = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $costs = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $km = BigDecimal::zero()->toScale(2, RoundingMode::HalfUp);
        $hours = BigDecimal::zero()->toScale(2, RoundingMode::HalfUp);
        $trips = 0;

        foreach ($summaries as $s) {
            $gross = $gross->plus(BigDecimal::of($s->gross_revenue));
            $costs = $costs->plus(BigDecimal::of($s->operating_costs));
            if ($s->distance_km !== null) {
                $km = $km->plus(BigDecimal::of($s->distance_km));
            }
            if ($s->working_hours !== null) {
                $hours = $hours->plus(BigDecimal::of($s->working_hours));
            }
            $trips += (int) ($s->trip_or_job_count ?? 0);
        }

        $netProfit = $gross->minus($costs)->toScale(4, RoundingMode::HalfUp);
        $marginPct = $gross->isPositive()
            ? $netProfit->multipliedBy(100)->dividedBy($gross, 2, RoundingMode::HalfUp)->__toString()
            : '0.00';

        $costPerKm = $km->isPositive() ? $costs->dividedBy($km, 4, RoundingMode::HalfUp)->__toString() : null;
        $revPerKm = $km->isPositive() ? $gross->dividedBy($km, 4, RoundingMode::HalfUp)->__toString() : null;
        $costPerHour = $hours->isPositive() ? $costs->dividedBy($hours, 4, RoundingMode::HalfUp)->__toString() : null;
        $netPerHour = $hours->isPositive() ? $netProfit->dividedBy($hours, 4, RoundingMode::HalfUp)->__toString() : null;

        return [
            'activity_id' => $activity->id,
            'name' => $activity->name,
            'currency_code' => $activity->currency_code,
            'summary_count' => $summaries->count(),
            'gross_revenue' => $gross->toScale(4, RoundingMode::HalfUp)->__toString(),
            'operating_costs' => $costs->toScale(4, RoundingMode::HalfUp)->__toString(),
            'net_profit' => $netProfit->__toString(),
            'profit_margin_percent' => $marginPct,
            'total_distance_km' => $km->toScale(2, RoundingMode::HalfUp)->__toString(),
            'total_working_hours' => $hours->toScale(2, RoundingMode::HalfUp)->__toString(),
            'total_trips' => $trips,
            'cost_per_km' => $costPerKm,
            'revenue_per_km' => $revPerKm,
            'cost_per_hour' => $costPerHour,
            'net_profit_per_hour' => $netPerHour,
        ];
    }
}
