<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Strategies;

use App\Domains\Liabilities\Contracts\InterestCalculationStrategyContract;
use App\Domains\Liabilities\DTOs\InterestAccrualDto;
use App\Domains\Liabilities\DTOs\LiabilityTermsDto;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class FixedFeeStrategy implements InterestCalculationStrategyContract
{
    public function accrueInterest(
        LiabilityTermsDto $terms,
        string $principal,
        string $fromDate,
        string $toDate,
    ): InterestAccrualDto {
        $actualDays = DayCountHelper::actualDays($fromDate, $toDate);
        $fixedFee = $this->totalFixedFee($terms);
        $n = max(1, $terms->termPeriods ?? 1);
        $perPeriodFee = $fixedFee->dividedBy((string) $n, $terms->currencyScale, RoundingMode::HalfUp);

        return new InterestAccrualDto(
            interestAmount: BigDecimal::zero()->toScale($terms->currencyScale, RoundingMode::HalfUp)->__toString(),
            actualDays: $actualDays,
            effectiveDays: $actualDays,
            feesAmount: $perPeriodFee->__toString(),
            breakdown: [
                'convention' => 'fixed_fee',
                'total_fixed_fee' => $fixedFee->toScale($terms->currencyScale, RoundingMode::HalfUp)->__toString(),
                'per_period_fee' => $perPeriodFee->__toString(),
            ],
        );
    }

    public function calculatePeriodicInstallment(LiabilityTermsDto $terms): string
    {
        $n = max(1, $terms->termPeriods ?? 1);
        $p = BigDecimal::of($terms->principalOriginal);
        $fixedFee = $this->totalFixedFee($terms);

        return $p->plus($fixedFee)
            ->dividedBy((string) $n, $terms->currencyScale, RoundingMode::HalfUp)
            ->__toString();
    }

    private function totalFixedFee(LiabilityTermsDto $terms): BigDecimal
    {
        if (isset($terms->customRuleConfig['fixed_fee_total'])) {
            return BigDecimal::of((string) $terms->customRuleConfig['fixed_fee_total']);
        }

        // Fallback: if interestRate is supplied as a flat_term markup %, compute P * rate/100; 0% => 0.00
        $rate = BigDecimal::of($terms->interestRate);
        if ($rate->isZero()) {
            return BigDecimal::zero();
        }

        return BigDecimal::of($terms->principalOriginal)
            ->multipliedBy($rate)
            ->dividedBy('100', DayCountHelper::INTERNAL_SCALE, RoundingMode::HalfUp);
    }
}
