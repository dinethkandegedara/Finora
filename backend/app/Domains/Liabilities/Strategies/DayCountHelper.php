<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Strategies;

use App\Domains\Liabilities\DTOs\LiabilityTermsDto;
use App\Domains\Liabilities\Enums\CompoundingFrequency;
use App\Domains\Liabilities\Enums\DayCountBasis;
use App\Domains\Liabilities\Enums\PaymentFrequency;
use App\Domains\Liabilities\Enums\RatePeriod;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

final class DayCountHelper
{
    public const INTERNAL_SCALE = 12;

    public static function actualDays(string $fromDate, string $toDate): int
    {
        $start = Carbon::parse($fromDate)->startOfDay();
        $end = Carbon::parse($toDate)->startOfDay();
        if ($end->lte($start)) {
            return 0;
        }

        return (int) $start->diffInDays($end);
    }

    public static function yearFraction(string $fromDate, string $toDate, DayCountBasis $basis): BigDecimal
    {
        $start = Carbon::parse($fromDate)->startOfDay();
        $end = Carbon::parse($toDate)->startOfDay();
        if ($end->lte($start)) {
            return BigDecimal::zero();
        }

        return match ($basis) {
            DayCountBasis::ACT_365 => BigDecimal::of((string) $start->diffInDays($end))
                ->dividedBy('365', self::INTERNAL_SCALE, RoundingMode::HalfUp),
            DayCountBasis::ACT_360 => BigDecimal::of((string) $start->diffInDays($end))
                ->dividedBy('360', self::INTERNAL_SCALE, RoundingMode::HalfUp),
            DayCountBasis::D30_360 => self::thirty360YearFraction($start, $end),
            DayCountBasis::WHOLE_MONTHS => BigDecimal::of((string) self::wholeMonths($start, $end))
                ->dividedBy('12', self::INTERNAL_SCALE, RoundingMode::HalfUp),
        };
    }

    /**
     * Converts percentage rate (e.g. '12.000000') to an annualized decimal fraction (e.g. '0.12').
     */
    public static function annualDecimalRate(LiabilityTermsDto $terms): BigDecimal
    {
        $rateFrac = BigDecimal::of($terms->interestRate)
            ->dividedBy('100', self::INTERNAL_SCALE, RoundingMode::HalfUp);

        return match ($terms->ratePeriod) {
            RatePeriod::ANNUAL => $rateFrac,
            RatePeriod::MONTHLY => $rateFrac->multipliedBy('12'),
            RatePeriod::DAILY => $rateFrac->multipliedBy(
                $terms->dayCountBasis === DayCountBasis::ACT_360 ? '360' : '365',
            ),
            RatePeriod::FLAT_TERM => $rateFrac,
        };
    }

    public static function periodsPerYear(PaymentFrequency $freq): int
    {
        return match ($freq) {
            PaymentFrequency::WEEKLY => 52,
            PaymentFrequency::BIWEEKLY => 26,
            PaymentFrequency::MONTHLY => 12,
            PaymentFrequency::QUARTERLY => 4,
            PaymentFrequency::MATURITY_BULLET, PaymentFrequency::IRREGULAR => 1,
        };
    }

    public static function compoundingPeriodsPerYear(CompoundingFrequency $freq, DayCountBasis $basis): int
    {
        return match ($freq) {
            CompoundingFrequency::NONE => 1,
            CompoundingFrequency::DAILY => $basis === DayCountBasis::ACT_360 ? 360 : 365,
            CompoundingFrequency::MONTHLY => 12,
            CompoundingFrequency::QUARTERLY => 4,
            CompoundingFrequency::ANNUAL => 1,
        };
    }

    private static function thirty360YearFraction(Carbon $start, Carbon $end): BigDecimal
    {
        $d1 = min(30, $start->day);
        $d2 = $d1 === 30 && $end->day === 31 ? 30 : $end->day;
        $days360 = ($end->year - $start->year) * 360 + ($end->month - $start->month) * 30 + ($d2 - $d1);

        return BigDecimal::of((string) max(0, $days360))
            ->dividedBy('360', self::INTERNAL_SCALE, RoundingMode::HalfUp);
    }

    private static function wholeMonths(Carbon $start, Carbon $end): int
    {
        $months = ($end->year - $start->year) * 12 + ($end->month - $start->month);
        if ($end->day > $start->day) {
            $months++;
        }

        return max(1, $months);
    }
}
