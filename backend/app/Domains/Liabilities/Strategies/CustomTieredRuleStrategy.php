<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Strategies;

use App\Domains\Liabilities\Contracts\InterestCalculationStrategyContract;
use App\Domains\Liabilities\DTOs\InterestAccrualDto;
use App\Domains\Liabilities\DTOs\LiabilityTermsDto;
use App\Domains\Liabilities\Enums\DayCountBasis;
use App\Domains\Liabilities\Services\CustomRuleConfigValidator;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Custom tiered lender & Gold Pawn strategy:
 * supports minimum_interest_days floor, duration rate tiers [{from_day, to_day, annual_rate}],
 * post_maturity_annual_rate, and ticket_fee / renewal_fee.
 */
class CustomTieredRuleStrategy implements InterestCalculationStrategyContract
{
    public function __construct(
        private readonly CustomRuleConfigValidator $validator = new CustomRuleConfigValidator,
    ) {}

    public function accrueInterest(
        LiabilityTermsDto $terms,
        string $principal,
        string $fromDate,
        string $toDate,
    ): InterestAccrualDto {
        $config = $this->validator->validate($terms->customRuleConfig);
        $actualDays = DayCountHelper::actualDays($fromDate, $toDate);
        $p = BigDecimal::of($principal);

        $ticketFee = isset($config['ticket_fee'])
            ? BigDecimal::of((string) $config['ticket_fee'])->toScale($terms->currencyScale, RoundingMode::HalfUp)
            : BigDecimal::zero()->toScale($terms->currencyScale, RoundingMode::HalfUp);

        if (! $p->isPositive() || ($actualDays <= 0 && ! isset($config['minimum_interest_days']))) {
            return new InterestAccrualDto(
                interestAmount: BigDecimal::zero()->toScale($terms->currencyScale, RoundingMode::HalfUp)->__toString(),
                actualDays: $actualDays,
                effectiveDays: 0,
                feesAmount: $ticketFee->__toString(),
            );
        }

        $minDays = isset($config['minimum_interest_days']) ? (int) $config['minimum_interest_days'] : 0;
        $effectiveDays = $actualDays > 0 ? max($actualDays, $minDays) : $minDays;
        $denom = $terms->dayCountBasis === DayCountBasis::ACT_360 ? '360' : '365';

        $tierBreakdown = [];
        $unroundedInterest = BigDecimal::zero();

        if (isset($config['tiers']) && is_array($config['tiers']) && $config['tiers'] !== []) {
            $coveredDays = 0;
            foreach ($config['tiers'] as $tier) {
                $fromDay = (int) $tier['from_day'];
                $toDay = $tier['to_day'] !== null ? (int) $tier['to_day'] : $effectiveDays;
                if ($effectiveDays < $fromDay) {
                    continue;
                }
                $tierEnd = min($effectiveDays, $toDay);
                $daysInTier = max(0, $tierEnd - $fromDay + 1);
                if ($daysInTier <= 0) {
                    continue;
                }

                $tierRate = BigDecimal::of((string) $tier['annual_rate'])
                    ->dividedBy('100', DayCountHelper::INTERNAL_SCALE, RoundingMode::HalfUp);
                $tierInt = $p->multipliedBy($tierRate)
                    ->multipliedBy((string) $daysInTier)
                    ->dividedBy($denom, DayCountHelper::INTERNAL_SCALE, RoundingMode::HalfUp);

                $unroundedInterest = $unroundedInterest->plus($tierInt);
                $coveredDays += $daysInTier;
                $tierBreakdown[] = [
                    'from_day' => $fromDay,
                    'to_day' => $tierEnd,
                    'days' => $daysInTier,
                    'annual_rate' => (string) $tier['annual_rate'],
                    'interest_unrounded' => $tierInt->__toString(),
                ];
            }

            // If effectiveDays exceeds all finite tiers, apply post_maturity_annual_rate or base rate
            if ($effectiveDays > $coveredDays) {
                $overflowDays = $effectiveDays - $coveredDays;
                $overflowRatePct = isset($config['post_maturity_annual_rate'])
                    ? (string) $config['post_maturity_annual_rate']
                    : $terms->interestRate;
                $overflowRate = BigDecimal::of($overflowRatePct)
                    ->dividedBy('100', DayCountHelper::INTERNAL_SCALE, RoundingMode::HalfUp);
                $overflowInt = $p->multipliedBy($overflowRate)
                    ->multipliedBy((string) $overflowDays)
                    ->dividedBy($denom, DayCountHelper::INTERNAL_SCALE, RoundingMode::HalfUp);
                $unroundedInterest = $unroundedInterest->plus($overflowInt);
                $tierBreakdown[] = [
                    'from_day' => $coveredDays + 1,
                    'to_day' => $effectiveDays,
                    'days' => $overflowDays,
                    'annual_rate' => $overflowRatePct,
                    'interest_unrounded' => $overflowInt->__toString(),
                ];
            }
        } else {
            $r = DayCountHelper::annualDecimalRate($terms);
            $unroundedInterest = $p->multipliedBy($r)
                ->multipliedBy((string) $effectiveDays)
                ->dividedBy($denom, DayCountHelper::INTERNAL_SCALE, RoundingMode::HalfUp);
        }

        $roundedInterest = $unroundedInterest->toScale($terms->currencyScale, RoundingMode::HalfUp);

        return new InterestAccrualDto(
            interestAmount: $roundedInterest->__toString(),
            actualDays: $actualDays,
            effectiveDays: $effectiveDays,
            feesAmount: $ticketFee->__toString(),
            breakdown: [
                'convention' => 'custom_tiered',
                'minimum_interest_days' => $minDays,
                'tiers' => $tierBreakdown,
            ],
        );
    }

    public function calculatePeriodicInstallment(LiabilityTermsDto $terms): string
    {
        return (new SimpleInterestStrategy)->calculatePeriodicInstallment($terms);
    }
}
