<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Strategies;

use App\Domains\Liabilities\Contracts\InterestCalculationStrategyContract;
use App\Domains\Liabilities\DTOs\InterestAccrualDto;
use App\Domains\Liabilities\DTOs\LiabilityTermsDto;
use App\Domains\Liabilities\Enums\CompoundingFrequency;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class CompoundInterestStrategy implements InterestCalculationStrategyContract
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

        if ($terms->compoundingFrequency === CompoundingFrequency::NONE) {
            return (new SimpleInterestStrategy)->accrueInterest($terms, $principal, $fromDate, $toDate);
        }

        $m = DayCountHelper::compoundingPeriodsPerYear($terms->compoundingFrequency, $terms->dayCountBasis);
        $t = DayCountHelper::yearFraction($fromDate, $toDate, $terms->dayCountBasis);
        $exponentDec = $t->multipliedBy((string) $m);

        $periodRate = $r->dividedBy((string) $m, DayCountHelper::INTERNAL_SCALE, RoundingMode::HalfUp);
        $onePlusRate = BigDecimal::one()->plus($periodRate);

        // Use exact BigDecimal integer power when m*t is an exact integer (e.g., 12 months in 1 year)
        $roundedExp = (int) $exponentDec->toScale(0, RoundingMode::HalfUp)->__toString();
        $isExactInt = $exponentDec->minus((string) $roundedExp)->abs()->isLessThan('0.000001') && $roundedExp >= 0;

        if ($isExactInt) {
            $factor = $onePlusRate->power($roundedExp);
        } else {
            // High-precision fractional exponent via exp(exp * ln(1+r/m)) -> wrapped back to BigDecimal
            $factorFloat = pow((float) $onePlusRate->__toString(), (float) $exponentDec->__toString());
            $factor = BigDecimal::of(sprintf('%.14F', $factorFloat));
        }

        $amount = $p->multipliedBy($factor)->toScale($terms->currencyScale, RoundingMode::HalfUp);
        $interest = $amount->minus($p->toScale($terms->currencyScale, RoundingMode::HalfUp))
            ->toScale($terms->currencyScale, RoundingMode::HalfUp);

        return new InterestAccrualDto(
            interestAmount: $interest->__toString(),
            actualDays: $actualDays,
            effectiveDays: $actualDays,
            breakdown: [
                'convention' => 'compound',
                'compounding_frequency' => $terms->compoundingFrequency->value,
                'periods_per_year' => $m,
                'compounded_amount' => $amount->__toString(),
            ],
        );
    }

    public function calculatePeriodicInstallment(LiabilityTermsDto $terms): string
    {
        return (new ReducingBalanceStrategy)->calculatePeriodicInstallment($terms);
    }
}
