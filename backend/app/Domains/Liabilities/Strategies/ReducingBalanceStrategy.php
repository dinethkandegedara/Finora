<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Strategies;

use App\Domains\Liabilities\Contracts\InterestCalculationStrategyContract;
use App\Domains\Liabilities\DTOs\InterestAccrualDto;
use App\Domains\Liabilities\DTOs\LiabilityTermsDto;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class ReducingBalanceStrategy implements InterestCalculationStrategyContract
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
        if ($r->isZero()) {
            return new InterestAccrualDto(
                interestAmount: BigDecimal::zero()->toScale($terms->currencyScale, RoundingMode::HalfUp)->__toString(),
                actualDays: $actualDays,
                effectiveDays: $actualDays,
            );
        }

        $ppy = DayCountHelper::periodsPerYear($terms->paymentFrequency);
        $periodicRate = $r->dividedBy((string) $ppy, DayCountHelper::INTERNAL_SCALE, RoundingMode::HalfUp);

        // Standard period interest = P * (r / ppy) when approximating a single installment cycle,
        // or exact day-count fraction when accruing between arbitrary dates
        $t = DayCountHelper::yearFraction($fromDate, $toDate, $terms->dayCountBasis);
        $interest = $p->multipliedBy($r)->multipliedBy($t)->toScale($terms->currencyScale, RoundingMode::HalfUp);

        return new InterestAccrualDto(
            interestAmount: $interest->__toString(),
            actualDays: $actualDays,
            effectiveDays: $actualDays,
            breakdown: [
                'convention' => 'reducing_balance',
                'periodic_rate' => $periodicRate->__toString(),
            ],
        );
    }

    /**
     * Exact EMI = P * i * (1+i)^n / ((1+i)^n - 1), or P / n when r = 0%.
     */
    public function calculatePeriodicInstallment(LiabilityTermsDto $terms): string
    {
        $n = max(1, $terms->termPeriods ?? 1);
        $p = BigDecimal::of($terms->principalOriginal);
        $r = DayCountHelper::annualDecimalRate($terms);

        if ($r->isZero()) {
            return $p->dividedBy((string) $n, $terms->currencyScale, RoundingMode::HalfUp)->__toString();
        }

        $ppy = DayCountHelper::periodsPerYear($terms->paymentFrequency);
        $i = $r->dividedBy((string) $ppy, DayCountHelper::INTERNAL_SCALE, RoundingMode::HalfUp);
        $factor = BigDecimal::one()->plus($i)->power($n);
        $numerator = $p->multipliedBy($i)->multipliedBy($factor);
        $denominator = $factor->minus(BigDecimal::one());

        return $numerator->dividedBy($denominator, $terms->currencyScale, RoundingMode::HalfUp)->__toString();
    }

    /**
     * Returns exact single-period interest (P * r / ppy) for amortization schedule generation.
     */
    public function periodicInterestForBalance(LiabilityTermsDto $terms, string $openingPrincipal): string
    {
        $p = BigDecimal::of($openingPrincipal);
        $r = DayCountHelper::annualDecimalRate($terms);
        if ($r->isZero() || ! $p->isPositive()) {
            return BigDecimal::zero()->toScale($terms->currencyScale, RoundingMode::HalfUp)->__toString();
        }

        $ppy = DayCountHelper::periodsPerYear($terms->paymentFrequency);
        $i = $r->dividedBy((string) $ppy, DayCountHelper::INTERNAL_SCALE, RoundingMode::HalfUp);

        return $p->multipliedBy($i)->toScale($terms->currencyScale, RoundingMode::HalfUp)->__toString();
    }
}
