<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Strategies;

use App\Domains\Liabilities\Contracts\InterestCalculationStrategyContract;
use App\Domains\Liabilities\DTOs\InterestAccrualDto;
use App\Domains\Liabilities\DTOs\LiabilityTermsDto;
use App\Domains\Liabilities\Enums\DayCountBasis;
use App\Domains\Liabilities\Enums\InterestConvention;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Handles daily_accrual, monthly_accrual, and annual_accrual conventions.
 */
class PeriodicAccrualStrategy implements InterestCalculationStrategyContract
{
    public function accrueInterest(
        LiabilityTermsDto $terms,
        string $principal,
        string $fromDate,
        string $toDate,
    ): InterestAccrualDto {
        $actualDays = DayCountHelper::actualDays($fromDate, $toDate);
        $p = BigDecimal::of($principal);
        if ($actualDays <= 0 || ! $p->isPositive()) {
            return new InterestAccrualDto(
                interestAmount: BigDecimal::zero()->toScale($terms->currencyScale, RoundingMode::HalfUp)->__toString(),
                actualDays: $actualDays,
                effectiveDays: 0,
            );
        }

        $r = DayCountHelper::annualDecimalRate($terms);
        $basis = match ($terms->interestConvention) {
            InterestConvention::MONTHLY_ACCRUAL => DayCountBasis::WHOLE_MONTHS,
            InterestConvention::DAILY_ACCRUAL => $terms->dayCountBasis === DayCountBasis::ACT_360
                ? DayCountBasis::ACT_360
                : DayCountBasis::ACT_365,
            default => $terms->dayCountBasis,
        };

        $t = DayCountHelper::yearFraction($fromDate, $toDate, $basis);
        $interest = $p->multipliedBy($r)->multipliedBy($t)->toScale($terms->currencyScale, RoundingMode::HalfUp);

        return new InterestAccrualDto(
            interestAmount: $interest->__toString(),
            actualDays: $actualDays,
            effectiveDays: $actualDays,
            breakdown: [
                'convention' => $terms->interestConvention->value,
                'effective_basis' => $basis->value,
                'year_fraction' => $t->__toString(),
            ],
        );
    }

    public function calculatePeriodicInstallment(LiabilityTermsDto $terms): string
    {
        return (new SimpleInterestStrategy)->calculatePeriodicInstallment($terms);
    }
}
