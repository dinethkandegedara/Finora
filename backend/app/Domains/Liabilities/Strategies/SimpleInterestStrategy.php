<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Strategies;

use App\Domains\Liabilities\Contracts\InterestCalculationStrategyContract;
use App\Domains\Liabilities\DTOs\InterestAccrualDto;
use App\Domains\Liabilities\DTOs\LiabilityTermsDto;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class SimpleInterestStrategy implements InterestCalculationStrategyContract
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
        $t = DayCountHelper::yearFraction($fromDate, $toDate, $terms->dayCountBasis);
        $interest = $p->multipliedBy($r)->multipliedBy($t)->toScale($terms->currencyScale, RoundingMode::HalfUp);

        return new InterestAccrualDto(
            interestAmount: $interest->__toString(),
            actualDays: $actualDays,
            effectiveDays: $actualDays,
            breakdown: [
                'convention' => 'simple',
                'day_count_basis' => $terms->dayCountBasis->value,
                'year_fraction' => $t->__toString(),
            ],
        );
    }

    public function calculatePeriodicInstallment(LiabilityTermsDto $terms): string
    {
        $n = max(1, $terms->termPeriods ?? 1);
        $p = BigDecimal::of($terms->principalOriginal);
        $r = DayCountHelper::annualDecimalRate($terms);
        $ppy = DayCountHelper::periodsPerYear($terms->paymentFrequency);
        $years = BigDecimal::of((string) $n)->dividedBy((string) $ppy, DayCountHelper::INTERNAL_SCALE, RoundingMode::HalfUp);
        $totalInterest = $p->multipliedBy($r)->multipliedBy($years);

        return $p->plus($totalInterest)
            ->dividedBy((string) $n, $terms->currencyScale, RoundingMode::HalfUp)
            ->__toString();
    }
}
