<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Services;

use App\Domains\Budgets\Enums\AllocationGroup;
use App\Domains\Budgets\Enums\BudgetPeriodStatus;
use App\Domains\Budgets\Enums\EnvelopeMovementType;
use App\Domains\Budgets\Enums\RolloverMode;
use App\Domains\Budgets\Models\BudgetAllocation;
use App\Domains\Budgets\Models\BudgetEnvelope;
use App\Domains\Budgets\Models\BudgetPeriod;
use App\Domains\Budgets\Models\EnvelopeMovement;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Services\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BudgetRolloverService
{
    public function __construct(
        private readonly BudgetVarianceService $varianceService,
        private readonly BudgetLifecycleService $lifecycleService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function previewClose(BudgetPeriod $period): array
    {
        $variance = $this->varianceService->calculate($period);
        $items = [];
        $totalRolloverIn = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $totalSweep = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);

        /** @var list<array<string, mixed>> $allocs */
        $allocs = $variance['allocations'];
        foreach ($allocs as $row) {
            $mode = RolloverMode::from((string) $row['rollover_mode']);
            $rem = BigDecimal::of((string) $row['remaining'])->toScale(4, RoundingMode::HalfUp);
            $nextRollover = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            $sweepAmount = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);

            if ($mode === RolloverMode::CARRY_POSITIVE) {
                $nextRollover = $rem->isPositive() ? $rem : BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            } elseif ($mode === RolloverMode::CARRY_BOTH) {
                $nextRollover = $rem;
            } elseif ($mode === RolloverMode::SWEEP_TO_SAVINGS) {
                $sweepAmount = $rem->isPositive() ? $rem : BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            }

            $totalRolloverIn = $totalRolloverIn->plus($nextRollover)->toScale(4, RoundingMode::HalfUp);
            $totalSweep = $totalSweep->plus($sweepAmount)->toScale(4, RoundingMode::HalfUp);

            $items[] = [
                'allocation_id' => $row['allocation_id'],
                'category_id' => $row['category_id'],
                'category_name' => $row['category_name'],
                'allocation_group' => $row['allocation_group'],
                'effective_budget' => $row['effective_budget'],
                'actual_spent' => $row['actual_spent'],
                'closing_variance' => $rem->__toString(),
                'rollover_mode' => $mode->value,
                'next_rollover_in' => $nextRollover->__toString(),
                'sweep_to_savings_amount' => $sweepAmount->__toString(),
            ];
        }

        return [
            'period_id' => $period->id,
            'period_label' => $period->period_label,
            'status' => $period->status->value,
            'next_period_start_date' => $period->end_date->copy()->addDay()->toDateString(),
            'total_rollover_in' => $totalRolloverIn->__toString(),
            'total_sweep_to_savings' => $totalSweep->__toString(),
            'items' => $items,
        ];
    }

    /**
     * @return array{closed_period: BudgetPeriod, next_period: BudgetPeriod, total_rollover_in: string, total_sweep_to_savings: string}
     */
    public function closeAndRollover(
        User $user,
        BudgetPeriod $period,
        ?int $savingsEnvelopeId = null,
    ): array {
        if ($period->status === BudgetPeriodStatus::CLOSED) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'BUDGET_PERIOD_ALREADY_CLOSED: This budget period has already been closed.',
                409,
            );
        }

        $preview = $this->previewClose($period);

        /** @var array{closed_period: BudgetPeriod, next_period: BudgetPeriod, total_rollover_in: string, total_sweep_to_savings: string} $result */
        $result = DB::transaction(function () use ($user, $period, $preview, $savingsEnvelopeId): array {
            /** @var BudgetPeriod $locked */
            $locked = BudgetPeriod::query()
                ->withoutTenantScope()
                ->with('budget')
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($period->id);

            if ($locked->status === BudgetPeriodStatus::CLOSED) {
                throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'BUDGET_PERIOD_ALREADY_CLOSED', 409);
            }

            $locked->update([
                'status' => BudgetPeriodStatus::CLOSED,
                'closed_at' => Carbon::now(),
            ]);

            $nextPeriod = $this->lifecycleService->ensurePeriodForDate(
                $locked->budget,
                $locked->end_date->copy()->addDay()->toDateString(),
                true,
            );

            $nextAllocs = $nextPeriod->allocations()->get();
            /** @var list<array<string, mixed>> $items */
            $items = $preview['items'];

            foreach ($items as $item) {
                $rollover = BigDecimal::of((string) $item['next_rollover_in'])->toScale(4, RoundingMode::HalfUp);
                if ($rollover->isZero()) {
                    continue;
                }

                $catId = $item['category_id'];
                /** @var BudgetAllocation|null $target */
                $target = $nextAllocs->first(static function (BudgetAllocation $a) use ($catId, $item): bool {
                    if ($catId !== null) {
                        return $a->category_id === $catId;
                    }

                    return $a->category_id === null && $a->allocation_group->value === $item['allocation_group'];
                });

                if ($target !== null) {
                    $newRoll = BigDecimal::of($target->rollover_in_amount)->plus($rollover)->toScale(4, RoundingMode::HalfUp);
                    $target->update(['rollover_in_amount' => $newRoll->__toString()]);
                }
            }

            $totalSweep = BigDecimal::of((string) $preview['total_sweep_to_savings'])->toScale(4, RoundingMode::HalfUp);
            if ($totalSweep->isPositive()) {
                if ($savingsEnvelopeId !== null) {
                    /** @var BudgetEnvelope $env */
                    $env = BudgetEnvelope::query()
                        ->withoutTenantScope()
                        ->where('user_id', $user->id)
                        ->lockForUpdate()
                        ->findOrFail($savingsEnvelopeId);
                    $env->update([
                        'current_balance' => BigDecimal::of($env->current_balance)->plus($totalSweep)->toScale(4, RoundingMode::HalfUp)->__toString(),
                    ]);
                    EnvelopeMovement::query()->create([
                        'user_id' => $user->id,
                        'budget_envelope_id' => $env->id,
                        'budget_period_id' => $locked->id,
                        'movement_type' => EnvelopeMovementType::ROLLOVER,
                        'amount' => $totalSweep->__toString(),
                        'movement_date' => Carbon::today()->toDateString(),
                        'memo' => "Surplus sweep from {$locked->period_label}",
                    ]);
                } else {
                    /** @var BudgetAllocation|null $savAlloc */
                    $savAlloc = $nextPeriod->allocations()
                        ->whereIn('allocation_group', [AllocationGroup::SAVINGS->value, AllocationGroup::EMERGENCY->value])
                        ->first();
                    if ($savAlloc !== null) {
                        $savAlloc->update([
                            'rollover_in_amount' => BigDecimal::of($savAlloc->rollover_in_amount)->plus($totalSweep)->toScale(4, RoundingMode::HalfUp)->__toString(),
                        ]);
                    } else {
                        BudgetAllocation::query()->create([
                            'user_id' => $user->id,
                            'budget_period_id' => $nextPeriod->id,
                            'category_id' => null,
                            'allocation_group' => AllocationGroup::SAVINGS,
                            'label' => 'Rollover Savings Sweep',
                            'planned_amount' => '0.0000',
                            'rollover_in_amount' => $totalSweep->__toString(),
                            'alert_threshold_percent' => 80,
                        ]);
                    }
                }
            }

            $this->auditLogger->record(
                eventType: 'budget_period.closed',
                userId: $user->id,
                auditableType: 'budget_period',
                auditableId: $locked->id,
                oldValues: null,
                newValues: [
                    'next_period_id' => $nextPeriod->id,
                    'total_rollover_in' => $preview['total_rollover_in'],
                    'total_sweep_to_savings' => $preview['total_sweep_to_savings'],
                ],
            );

            return [
                'closed_period' => $locked->refresh(),
                'next_period' => $nextPeriod->refresh()->load('allocations.category'),
                'total_rollover_in' => (string) $preview['total_rollover_in'],
                'total_sweep_to_savings' => (string) $preview['total_sweep_to_savings'],
            ];
        });

        return $result;
    }
}
