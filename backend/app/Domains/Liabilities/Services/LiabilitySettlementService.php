<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\DTOs\LiabilityTermsDto;
use App\Domains\Liabilities\Enums\LiabilityStatus;
use App\Domains\Liabilities\Enums\PaymentType;
use App\Domains\Liabilities\Enums\ScheduleStatus;
use App\Domains\Liabilities\Models\Liability;
use App\Domains\Liabilities\Models\LiabilitySchedule;
use App\Domains\Liabilities\Strategies\InterestStrategyFactory;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Services\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class LiabilitySettlementService
{
    public function __construct(
        private readonly InterestStrategyFactory $strategyFactory,
        private readonly LiabilityManagementService $managementService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function recordLateFee(
        User $user,
        Liability $liability,
        string $feeAmount,
        ?int $scheduleId = null,
        ?string $notes = null,
    ): Liability {
        $fee = BigDecimal::of($feeAmount)->toScale(4, RoundingMode::HalfUp);
        if (! $fee->isPositive()) {
            throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'Late fee amount must be positive.', 422);
        }

        return DB::transaction(function () use ($user, $liability, $fee, $scheduleId, $notes): Liability {
            /** @var Liability $locked */
            $locked = Liability::query()->withoutTenantScope()->lockForUpdate()->findOrFail($liability->id);

            if (in_array($locked->status, [LiabilityStatus::PAID_OFF, LiabilityStatus::SETTLED_EARLY, LiabilityStatus::CLOSED], true)) {
                throw new FinoraDomainException(ErrorCode::HISTORICAL_OCCURRENCE_IMMUTABLE, 'Cannot post late fee on a closed liability.', 409);
            }

            $newUnpaidFees = BigDecimal::of($locked->unpaid_fees)->plus($fee)->toScale(4, RoundingMode::HalfUp);
            $locked->update(['unpaid_fees' => $newUnpaidFees->__toString()]);

            /** @var LiabilitySchedule|null $sched */
            $sched = $scheduleId !== null
                ? LiabilitySchedule::query()->withoutTenantScope()->where('liability_id', $locked->id)->find($scheduleId)
                : LiabilitySchedule::query()->withoutTenantScope()
                    ->where('liability_id', $locked->id)
                    ->whereIn('status', [ScheduleStatus::OVERDUE->value, ScheduleStatus::DUE->value, ScheduleStatus::UPCOMING->value, ScheduleStatus::PARTIAL->value])
                    ->orderBy('installment_number')
                    ->first();

            if ($sched !== null) {
                $newSchedFee = BigDecimal::of($sched->scheduled_fees)->plus($fee)->toScale(4, RoundingMode::HalfUp);
                $newSchedTotal = BigDecimal::of($sched->scheduled_total)->plus($fee)->toScale(4, RoundingMode::HalfUp);
                $sched->update([
                    'scheduled_fees' => $newSchedFee->__toString(),
                    'scheduled_total' => $newSchedTotal->__toString(),
                    'status' => ScheduleStatus::OVERDUE,
                ]);
            }

            $this->auditLogger->record(
                eventType: 'liability.late_fee_posted',
                userId: $user->id,
                auditableType: Liability::class,
                auditableId: $locked->id,
                newValues: [
                    'fee_amount' => $fee->__toString(),
                    'schedule_id' => $sched?->id,
                    'unpaid_fees' => $newUnpaidFees->__toString(),
                    'notes' => $notes,
                ],
            );

            return $locked->refresh()->load(['schedules', 'payments']);
        });
    }

    /**
     * Pure read-only early settlement payoff quote (never mutates the liability).
     *
     * @return array<string, mixed>
     */
    public function quoteEarlySettlement(
        Liability $liability,
        string $settlementDate,
        string $earlyTerminationFee = '0.0000',
        string $interestRebate = '0.0000',
    ): array {
        $principal = BigDecimal::of($liability->principal_outstanding)->toScale(4, RoundingMode::HalfUp);
        $unpaidFees = BigDecimal::of($liability->unpaid_fees)->toScale(4, RoundingMode::HalfUp);
        $existingAccrued = BigDecimal::of($liability->accrued_interest_unpaid)->toScale(4, RoundingMode::HalfUp);
        $etf = BigDecimal::of($earlyTerminationFee)->toScale(4, RoundingMode::HalfUp);
        $rebate = BigDecimal::of($interestRebate)->toScale(4, RoundingMode::HalfUp);

        $terms = LiabilityTermsDto::fromModel($liability);
        $strategy = $this->strategyFactory->make($liability->interest_convention);
        $accrual = $strategy->accrueInterest(
            $terms,
            $principal->__toString(),
            $liability->last_accrual_date->toDateString(),
            $settlementDate,
        );

        $freshAccrued = BigDecimal::of($accrual->interestAmount)->toScale(4, RoundingMode::HalfUp);
        $totalAccrued = $existingAccrued->plus($freshAccrued)->toScale(4, RoundingMode::HalfUp);
        $netInterest = $totalAccrued->minus($rebate);
        if ($netInterest->isNegative()) {
            $netInterest = BigDecimal::zero();
        }
        $netInterest = $netInterest->toScale(4, RoundingMode::HalfUp);

        $totalFees = $unpaidFees->plus($etf)->toScale(4, RoundingMode::HalfUp);
        $netSettlement = $principal->plus($netInterest)->plus($totalFees)->toScale(4, RoundingMode::HalfUp);

        $futureScheduledInterest = (string) LiabilitySchedule::query()
            ->withoutTenantScope()
            ->where('liability_id', $liability->id)
            ->whereIn('status', [ScheduleStatus::UPCOMING->value, ScheduleStatus::DUE->value, ScheduleStatus::OVERDUE->value])
            ->selectRaw('COALESCE(SUM(scheduled_interest), 0) as total')
            ->value('total');

        $saved = BigDecimal::of($futureScheduledInterest)->minus($netInterest);
        if ($saved->isNegative()) {
            $saved = BigDecimal::zero();
        }

        return [
            'liability_id' => $liability->id,
            'currency_code' => $liability->currency_code,
            'settlement_date' => $settlementDate,
            'accrual_days' => $accrual->actualDays,
            'effective_days' => $accrual->effectiveDays,
            'principal_outstanding' => $principal->__toString(),
            'accrued_interest_to_date' => $totalAccrued->__toString(),
            'interest_rebate' => $rebate->__toString(),
            'net_interest_payable' => $netInterest->__toString(),
            'unpaid_fees' => $unpaidFees->__toString(),
            'early_termination_fee' => $etf->__toString(),
            'net_settlement_amount' => $netSettlement->__toString(),
            'estimated_future_interest_saved' => $saved->toScale(4, RoundingMode::HalfUp)->__toString(),
        ];
    }

    /**
     * Atomically executes early settlement, zeroes liability balances, and waives remaining future schedules.
     *
     * @return array<string, mixed>
     */
    public function settleEarly(
        User $user,
        Liability $liability,
        int $financialAccountId,
        string $settlementDate,
        string $earlyTerminationFee = '0.0000',
        string $interestRebate = '0.0000',
        ?string $notes = null,
    ): array {
        return DB::transaction(function () use ($user, $liability, $financialAccountId, $settlementDate, $earlyTerminationFee, $interestRebate, $notes): array {
            /** @var Liability $locked */
            $locked = Liability::query()->withoutTenantScope()->lockForUpdate()->findOrFail($liability->id);

            if (in_array($locked->status, [LiabilityStatus::PAID_OFF, LiabilityStatus::SETTLED_EARLY, LiabilityStatus::CLOSED], true)) {
                throw new FinoraDomainException(
                    ErrorCode::HISTORICAL_OCCURRENCE_IMMUTABLE,
                    'Liability is already paid off or settled early.',
                    409,
                );
            }

            $quote = $this->quoteEarlySettlement($locked, $settlementDate, $earlyTerminationFee, $interestRebate);
            $totalFees = BigDecimal::of((string) $quote['unpaid_fees'])
                ->plus((string) $quote['early_termination_fee'])
                ->toScale(4, RoundingMode::HalfUp);

            $payment = $this->managementService->recordRepayment($user, $locked, [
                'financial_account_id' => $financialAccountId,
                'payment_date' => $settlementDate,
                'payment_type' => PaymentType::EARLY_SETTLEMENT->value,
                'total_paid' => (string) $quote['net_settlement_amount'],
                'principal_component' => (string) $quote['principal_outstanding'],
                'interest_component' => (string) $quote['net_interest_payable'],
                'fee_component' => $totalFees->__toString(),
                'notes' => $notes ?? 'Early settlement payoff',
            ]);

            LiabilitySchedule::query()
                ->withoutTenantScope()
                ->where('liability_id', $locked->id)
                ->whereIn('status', [ScheduleStatus::UPCOMING->value, ScheduleStatus::DUE->value, ScheduleStatus::OVERDUE->value])
                ->update(['status' => ScheduleStatus::WAIVED->value]);

            $locked->update([
                'principal_outstanding' => '0.0000',
                'accrued_interest_unpaid' => '0.0000',
                'unpaid_fees' => '0.0000',
                'status' => LiabilityStatus::SETTLED_EARLY,
            ]);

            return [
                'liability_id' => $locked->id,
                'status' => LiabilityStatus::SETTLED_EARLY->value,
                'payment_id' => $payment->id,
                'quote' => $quote,
            ];
        });
    }
}
