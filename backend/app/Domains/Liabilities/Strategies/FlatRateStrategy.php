<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Strategies;

use App\Domains\Liabilities\Contracts\InterestCalculationStrategyContract;
use App\Domains\Liabilities\DTOs\InterestAccrualDto;
use App\Domains\Liabilities\DTOs\LiabilityTermsDto;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class FlatRateStrategy implements InterestCalculationStrategyContract
{
    public function __construct(
        private readonly EffectiveAprCalculator $aprCalculator = new EffectiveAprCalculator,
    ) {}

    public function accrueInterest(
        LiabilityTermsDto $terms,
        string $principal,
        string $fromDate,
        string $toDate,
    ): InterestAccrualDto {
        $actualDays = DayCountHelper::actualDays($fromDate, $toDate);
        $p0 = BigDecimal::of($terms->principalOriginal);
        $r = DayCountHelper::annualDecimalRate($terms);
        $n = max(1, $terms->termPeriods ?? 1);
        $ppy = DayCountHelper::periodsPerYear($terms->paymentFrequency);

        $years = BigDecimal::of((string) $n)->dividedBy((string) $ppy, DayCountHelper::INTERNAL_SCALE, RoundingMode::HalfUp);
        $totalFlatInterest = $p0->multipliedBy($r)->multipliedBy($years)->toScale($terms->currencyScale, RoundingMode::HalfUp);
        $emi = $this->calculatePeriodicInstallment($terms);
        $apr = $this->aprCalculator->calculate($terms->principalOriginal, $emi, $n, $ppy);

        $t = DayCountHelper::yearFraction($fromDate, $toDate, $terms->dayCountBasis);
        $accrued = $actualDays > 0
            ? $p0->multipliedBy($r)->multipliedBy($t)->toScale($terms->currencyScale, RoundingMode::HalfUp)
            : BigDecimal::zero()->toScale($terms->currencyScale, RoundingMode::HalfUp);

        return new InterestAccrualDto(
            interestAmount: $accrued->__toString(),
            actualDays: $actualDays,
            effectiveDays: $actualDays,
            monthlyIrrPercent: $apr['periodic_irr_percent'],
            nominalAprPercent: $apr['nominal_apr_percent'],
            effectiveAprPercent: $apr['effective_apr_percent'],
            breakdown: [
                'convention' => 'flat_rate',
                'total_flat_interest' => $totalFlatInterest->__toString(),
                'periodic_installment' => $emi,
            ],
        );
    }

    public function calculatePeriodicInstallment(LiabilityTermsDto $terms): string
    {
        $n = max(1, $terms->termPeriods ?? 1);
        $p0 = BigDecimal::of($terms->principalOriginal);
        $r = DayCountHelper::annualDecimalRate($terms);
        $ppy = DayCountHelper::periodsPerYear($terms->paymentFrequency);
        $years = BigDecimal::of((string) $n)->dividedBy((string) $ppy, DayCountHelper::INTERNAL_SCALE, RoundingMode::HalfUp);
        $totalInterest = $p0->multipliedBy($r)->multipliedBy($years);

        return $p0->plus($totalInterest)
            ->dividedBy((string) $n, $terms->currencyScale, RoundingMode::HalfUp)
            ->__toString();
    }
}
