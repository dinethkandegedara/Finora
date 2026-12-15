<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Services;

use App\Domains\Liabilities\DTOs\AmortizationScheduleDto;
use App\Domains\Liabilities\DTOs\LiabilityTermsDto;
use App\Domains\Liabilities\Enums\InterestConvention;
use App\Domains\Liabilities\Enums\PaymentFrequency;
use App\Domains\Liabilities\Enums\PrepaymentMode;
use App\Domains\Liabilities\Enums\ScheduleStatus;
use App\Domains\Liabilities\Models\Liability;
use App\Domains\Liabilities\Models\LiabilitySchedule;
use App\Domains\Liabilities\Strategies\DayCountHelper;
use App\Domains\Liabilities\Strategies\EffectiveAprCalculator;
use App\Domains\Liabilities\Strategies\InterestStrategyFactory;
use App\Domains\Liabilities\Strategies\ReducingBalanceStrategy;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AmortizationScheduleService
{
    public function __construct(
        private readonly InterestStrategyFactory $strategyFactory = new InterestStrategyFactory,
        private readonly EffectiveAprCalculator $aprCalculator = new EffectiveAprCalculator,
    ) {}

    public function buildSchedule(
        LiabilityTermsDto $terms,
        string $startDate,
        ?string $firstPaymentDate = null,
        ?string $fixedEmiOverride = null,
        int $startingInstallmentNumber = 1,
    ): AmortizationScheduleDto {
        $scale = $terms->currencyScale;
        $principal = BigDecimal::of($terms->principalOriginal)->toScale($scale, RoundingMode::HalfUp);
        $start = Carbon::parse($startDate)->startOfDay();
        $firstDue = $firstPaymentDate !== null
            ? Carbon::parse($firstPaymentDate)->startOfDay()
            : $this->advanceDate($start, $terms->paymentFrequency, 1);

        // Maturity bullet or single-period loan -> single final row
        if ($terms->paymentFrequency === PaymentFrequency::MATURITY_BULLET || ($terms->termPeriods !== null && $terms->termPeriods <= 1)) {
            $maturityDate = $firstPaymentDate !== null
                ? Carbon::parse($firstPaymentDate)->startOfDay()
                : $start->copy()->addMonths(max(1, $terms->termPeriods ?? 1));
            $strategy = $this->strategyFactory->make($terms->interestConvention);
            $accrual = $strategy->accrueInterest($terms, $principal->__toString(), $start->toDateString(), $maturityDate->toDateString());
            $interest = BigDecimal::of($accrual->interestAmount)->toScale($scale, RoundingMode::HalfUp);
            $fees = BigDecimal::of($accrual->feesAmount)->toScale($scale, RoundingMode::HalfUp);
            $total = $principal->plus($interest)->plus($fees)->toScale($scale, RoundingMode::HalfUp);

            return new AmortizationScheduleDto(
                installments: [[
                    'installment_number' => $startingInstallmentNumber,
                    'due_date' => $maturityDate->toDateString(),
                    'opening_principal' => $principal->toScale(4, RoundingMode::HalfUp)->__toString(),
                    'scheduled_principal' => $principal->toScale(4, RoundingMode::HalfUp)->__toString(),
                    'scheduled_interest' => $interest->toScale(4, RoundingMode::HalfUp)->__toString(),
                    'scheduled_fees' => $fees->toScale(4, RoundingMode::HalfUp)->__toString(),
                    'scheduled_total' => $total->toScale(4, RoundingMode::HalfUp)->__toString(),
                    'closing_principal' => '0.0000',
                ]],
                summary: [
                    'total_principal' => $principal->toScale(4, RoundingMode::HalfUp)->__toString(),
                    'total_interest' => $interest->toScale(4, RoundingMode::HalfUp)->__toString(),
                    'total_fees' => $fees->toScale(4, RoundingMode::HalfUp)->__toString(),
                    'total_payable' => $total->toScale(4, RoundingMode::HalfUp)->__toString(),
                    'periodic_installment' => $total->toScale(4, RoundingMode::HalfUp)->__toString(),
                    'monthly_irr_percent' => $accrual->monthlyIrrPercent,
                    'nominal_apr_percent' => $accrual->nominalAprPercent,
                    'effective_apr_percent' => $accrual->effectiveAprPercent,
                ],
            );
        }

        $n = max(1, min(600, $terms->termPeriods ?? 12));
        $strategy = $this->strategyFactory->make($terms->interestConvention);
        $emi = $fixedEmiOverride !== null
            ? BigDecimal::of($fixedEmiOverride)->toScale($scale, RoundingMode::HalfUp)
            : BigDecimal::of($strategy->calculatePeriodicInstallment($terms))->toScale($scale, RoundingMode::HalfUp);

        $ppy = DayCountHelper::periodsPerYear($terms->paymentFrequency);
        $annualRate = DayCountHelper::annualDecimalRate($terms);

        $rows = [];
        $opening = $principal;
        $totalPrincipal = BigDecimal::zero();
        $totalInterest = BigDecimal::zero();
        $totalFees = BigDecimal::zero();

        $reducing = new ReducingBalanceStrategy;
        $flatPerPeriodInterest = null;
        $fixedPerPeriodFee = null;
        if ($terms->interestConvention === InterestConvention::FLAT_RATE) {
            $years = BigDecimal::of((string) $n)->dividedBy((string) $ppy, DayCountHelper::INTERNAL_SCALE, RoundingMode::HalfUp);
            $flatTotalInt = $principal->multipliedBy($annualRate)->multipliedBy($years)->toScale($scale, RoundingMode::HalfUp);
            $flatPerPeriodInterest = $flatTotalInt->dividedBy((string) $n, $scale, RoundingMode::HalfUp);
        } elseif ($terms->interestConvention === InterestConvention::FIXED_FEE) {
            $acc = $strategy->accrueInterest($terms, $principal->__toString(), $start->toDateString(), $firstDue->toDateString());
            $fixedPerPeriodFee = BigDecimal::of($acc->feesAmount)->toScale($scale, RoundingMode::HalfUp);
        }

        $evenPrincipal = $principal->dividedBy((string) $n, $scale, RoundingMode::HalfUp);

        for ($k = 1; $k <= $n; $k++) {
            if (! $opening->isPositive()) {
                break;
            }

            $dueDate = $k === 1
                ? $firstDue->copy()
                : $this->advanceDate($firstDue, $terms->paymentFrequency, $k - 1);
            $prevDate = $k === 1
                ? $start->copy()
                : $this->advanceDate($firstDue, $terms->paymentFrequency, $k - 2);

            $isLast = $k === $n;
            $schedFees = BigDecimal::zero()->toScale($scale, RoundingMode::HalfUp);

            if ($terms->interestConvention === InterestConvention::REDUCING_BALANCE || $terms->interestConvention === InterestConvention::COMPOUND) {
                $schedInterest = BigDecimal::of($reducing->periodicInterestForBalance($terms, $opening->__toString()))
                    ->toScale($scale, RoundingMode::HalfUp);
                $schedPrincipal = $isLast
                    ? $opening
                    : $emi->minus($schedInterest)->toScale($scale, RoundingMode::HalfUp);
                if ($schedPrincipal->isNegative()) {
                    $schedPrincipal = BigDecimal::zero()->toScale($scale, RoundingMode::HalfUp);
                }
                if ($schedPrincipal->isGreaterThan($opening)) {
                    $schedPrincipal = $opening;
                }
            } elseif ($terms->interestConvention === InterestConvention::FLAT_RATE) {
                $schedInterest = $flatPerPeriodInterest;
                $schedPrincipal = $isLast ? $opening : $evenPrincipal;
            } elseif ($terms->interestConvention === InterestConvention::FIXED_FEE) {
                $schedInterest = BigDecimal::zero()->toScale($scale, RoundingMode::HalfUp);
                $schedFees = $fixedPerPeriodFee;
                $schedPrincipal = $isLast ? $opening : $evenPrincipal;
            } else {
                $acc = $strategy->accrueInterest($terms, $opening->__toString(), $prevDate->toDateString(), $dueDate->toDateString());
                $schedInterest = BigDecimal::of($acc->interestAmount)->toScale($scale, RoundingMode::HalfUp);
                $schedPrincipal = $isLast ? $opening : $evenPrincipal;
            }

            $closing = $opening->minus($schedPrincipal)->toScale($scale, RoundingMode::HalfUp);
            $schedTotal = $schedPrincipal->plus($schedInterest)->plus($schedFees)->toScale($scale, RoundingMode::HalfUp);

            $rows[] = [
                'installment_number' => $startingInstallmentNumber + $k - 1,
                'due_date' => $dueDate->toDateString(),
                'opening_principal' => $opening->toScale(4, RoundingMode::HalfUp)->__toString(),
                'scheduled_principal' => $schedPrincipal->toScale(4, RoundingMode::HalfUp)->__toString(),
                'scheduled_interest' => $schedInterest->toScale(4, RoundingMode::HalfUp)->__toString(),
                'scheduled_fees' => $schedFees->toScale(4, RoundingMode::HalfUp)->__toString(),
                'scheduled_total' => $schedTotal->toScale(4, RoundingMode::HalfUp)->__toString(),
                'closing_principal' => $closing->toScale(4, RoundingMode::HalfUp)->__toString(),
            ];

            $totalPrincipal = $totalPrincipal->plus($schedPrincipal);
            $totalInterest = $totalInterest->plus($schedInterest);
            $totalFees = $totalFees->plus($schedFees);
            $opening = $closing;
        }

        $totalPayable = $totalPrincipal->plus($totalInterest)->plus($totalFees);
        $apr = $terms->interestConvention === InterestConvention::FLAT_RATE
            ? $this->aprCalculator->calculate($principal->__toString(), $emi->__toString(), count($rows), $ppy)
            : ['periodic_irr_percent' => null, 'nominal_apr_percent' => null, 'effective_apr_percent' => null];

        return new AmortizationScheduleDto(
            installments: $rows,
            summary: [
                'total_principal' => $totalPrincipal->toScale(4, RoundingMode::HalfUp)->__toString(),
                'total_interest' => $totalInterest->toScale(4, RoundingMode::HalfUp)->__toString(),
                'total_fees' => $totalFees->toScale(4, RoundingMode::HalfUp)->__toString(),
                'total_payable' => $totalPayable->toScale(4, RoundingMode::HalfUp)->__toString(),
                'periodic_installment' => $emi->toScale(4, RoundingMode::HalfUp)->__toString(),
                'monthly_irr_percent' => $apr['periodic_irr_percent'],
                'nominal_apr_percent' => $apr['nominal_apr_percent'],
                'effective_apr_percent' => $apr['effective_apr_percent'],
            ],
        );
    }

    public function persistSchedule(Liability $liability, AmortizationScheduleDto $schedule): void
    {
        DB::transaction(function () use ($liability, $schedule): void {
            $now = now();
            $inserts = [];
            foreach ($schedule->installments as $row) {
                $inserts[] = [
                    'user_id' => $liability->user_id,
                    'liability_id' => $liability->id,
                    'installment_number' => $row['installment_number'],
                    'due_date' => $row['due_date'],
                    'opening_principal' => $row['opening_principal'],
                    'scheduled_principal' => $row['scheduled_principal'],
                    'scheduled_interest' => $row['scheduled_interest'],
                    'scheduled_fees' => $row['scheduled_fees'],
                    'scheduled_total' => $row['scheduled_total'],
                    'closing_principal' => $row['closing_principal'],
                    'paid_amount' => '0.0000',
                    'status' => ScheduleStatus::UPCOMING->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($inserts !== []) {
                LiabilitySchedule::query()->insert($inserts);
            }
        });
    }

    /**
     * Preserves all paid/partial historical installments untouched and regenerates only future upcoming/due rows
     * from current principal_outstanding respecting prepayment_mode (reduce_term vs recast_installment).
     */
    public function regenerateFutureSchedule(Liability $liability): AmortizationScheduleDto
    {
        return DB::transaction(function () use ($liability): AmortizationScheduleDto {
            $historical = LiabilitySchedule::query()
                ->withoutTenantScope()
                ->where('liability_id', $liability->id)
                ->whereIn('status', [ScheduleStatus::PAID->value, ScheduleStatus::PARTIAL->value])
                ->orderBy('installment_number')
                ->get();

            $futureRows = LiabilitySchedule::query()
                ->withoutTenantScope()
                ->where('liability_id', $liability->id)
                ->whereIn('status', [ScheduleStatus::UPCOMING->value, ScheduleStatus::DUE->value, ScheduleStatus::OVERDUE->value])
                ->orderBy('installment_number')
                ->get();

            $remainingCount = max(1, $futureRows->count());
            $firstFuture = $futureRows->first();
            $firstHistorical = $historical->first();
            $originalEmi = $firstFuture !== null
                ? $firstFuture->scheduled_total
                : ($firstHistorical !== null ? $firstHistorical->scheduled_total : null);
            $nextStartDue = $firstFuture !== null ? $firstFuture->due_date->toDateString() : null;
            $nextInstNumber = ($historical->max('installment_number') ?? 0) + 1;

            LiabilitySchedule::query()
                ->withoutTenantScope()
                ->where('liability_id', $liability->id)
                ->whereIn('status', [ScheduleStatus::UPCOMING->value, ScheduleStatus::DUE->value, ScheduleStatus::OVERDUE->value])
                ->delete();

            if (! BigDecimal::of($liability->principal_outstanding)->isPositive()) {
                return new AmortizationScheduleDto(
                    installments: [],
                    summary: [
                        'total_principal' => '0.0000',
                        'total_interest' => '0.0000',
                        'total_fees' => '0.0000',
                        'total_payable' => '0.0000',
                        'periodic_installment' => '0.0000',
                        'monthly_irr_percent' => null,
                        'nominal_apr_percent' => null,
                        'effective_apr_percent' => null,
                    ],
                );
            }

            $baseTerms = LiabilityTermsDto::fromModel($liability);
            $regenTerms = new LiabilityTermsDto(
                interestConvention: $baseTerms->interestConvention,
                principalOriginal: $liability->principal_outstanding,
                interestRate: $baseTerms->interestRate,
                dayCountBasis: $baseTerms->dayCountBasis,
                compoundingFrequency: $baseTerms->compoundingFrequency,
                ratePeriod: $baseTerms->ratePeriod,
                paymentFrequency: $baseTerms->paymentFrequency,
                termPeriods: $remainingCount,
                currencyScale: $baseTerms->currencyScale,
                customRuleConfig: $baseTerms->customRuleConfig,
            );

            $fixedEmi = $liability->prepayment_mode === PrepaymentMode::REDUCE_TERM && $originalEmi !== null
                ? $originalEmi
                : null;

            $schedule = $this->buildSchedule(
                terms: $regenTerms,
                startDate: $liability->last_accrual_date->toDateString(),
                firstPaymentDate: $nextStartDue,
                fixedEmiOverride: $fixedEmi,
                startingInstallmentNumber: (int) $nextInstNumber,
            );

            $this->persistSchedule($liability, $schedule);

            return $schedule;
        });
    }

    private function advanceDate(Carbon $base, PaymentFrequency $frequency, int $steps): Carbon
    {
        return match ($frequency) {
            PaymentFrequency::WEEKLY => $base->copy()->addWeeks($steps),
            PaymentFrequency::BIWEEKLY => $base->copy()->addWeeks($steps * 2),
            PaymentFrequency::MONTHLY => $base->copy()->addMonthsNoOverflow($steps),
            PaymentFrequency::QUARTERLY => $base->copy()->addMonthsNoOverflow($steps * 3),
            PaymentFrequency::MATURITY_BULLET, PaymentFrequency::IRREGULAR => $base->copy()->addMonthsNoOverflow($steps),
        };
    }
}
