<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Services;

use App\Domains\Budgets\Enums\AllocationGroup;
use App\Domains\Budgets\Events\BudgetThresholdCrossed;
use App\Domains\Budgets\Models\BudgetPeriod;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class BudgetAlertEvaluatorService
{
    private const MIN_DAYS_FOR_PACE = 5;

    public function __construct(
        private readonly BudgetVarianceService $varianceService,
    ) {}

    /**
     * Evaluates threshold and burn-rate pace alerts for a budget period.
     *
     * @return array<string, mixed>
     */
    public function evaluate(BudgetPeriod $period, bool $dispatchEvents = false): array
    {
        $variance = $this->varianceService->calculate($period);

        $daysElapsed = (int) $variance['days_elapsed'];
        $totalDays = (int) $variance['total_days'];
        $paceActive = $daysElapsed >= self::MIN_DAYS_FOR_PACE;

        $alerts = [];
        $dispatchedKeys = [];
        $exceededCount = 0;
        $warningCount = 0;
        $paceCount = 0;

        $savingsPlannedTotal = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $savingsItems = [];

        /** @var list<array<string, mixed>> $allocations */
        $allocations = is_array($variance['allocations']) ? $variance['allocations'] : [];

        foreach ($allocations as $row) {
            $allocationId = (int) $row['allocation_id'];
            $categoryName = (string) $row['category_name'];
            $group = (string) $row['allocation_group'];
            $effective = BigDecimal::of((string) $row['effective_budget'])->toScale(4, RoundingMode::HalfUp);
            $actual = BigDecimal::of((string) $row['actual_spent'])->toScale(4, RoundingMode::HalfUp);
            $utilPct = BigDecimal::of((string) $row['utilization_percent'])->toScale(2, RoundingMode::HalfUp);
            $threshold = BigDecimal::of((string) $row['alert_threshold_percent'])->toScale(2, RoundingMode::HalfUp);

            if ($group === AllocationGroup::SAVINGS->value || $group === AllocationGroup::EMERGENCY->value) {
                $planned = BigDecimal::of((string) $row['planned_amount'])->toScale(4, RoundingMode::HalfUp);
                $savingsPlannedTotal = $savingsPlannedTotal->plus($planned)->toScale(4, RoundingMode::HalfUp);
                $savingsItems[] = [
                    'allocation_id' => $allocationId,
                    'allocation_group' => $group,
                    'label' => $categoryName,
                    'planned_amount' => $planned->__toString(),
                    'effective_budget' => $effective->__toString(),
                ];
            }

            $isExceeded = ($effective->isPositive() && $actual->isGreaterThanOrEqualTo($effective))
                || ($effective->isZero() && $actual->isPositive());

            if ($isExceeded) {
                $exceededCount++;
                $overrun = $actual->minus($effective)->toScale(4, RoundingMode::HalfUp);
                $alerts[] = [
                    'allocation_id' => $allocationId,
                    'category_id' => $row['category_id'],
                    'category_name' => $categoryName,
                    'alert_level' => 'exceeded',
                    'severity' => 'danger',
                    'utilization_percent' => $utilPct->__toString(),
                    'alert_threshold_percent' => (int) $row['alert_threshold_percent'],
                    'actual_spent' => $actual->__toString(),
                    'effective_budget' => $effective->__toString(),
                    'overrun_amount' => $overrun->__toString(),
                    'projected_end_spend' => null,
                    'message' => sprintf('%s has reached %s%% of its budget.', $categoryName, $utilPct->__toString()),
                ];

                if ($dispatchEvents) {
                    $this->dispatchOnce($dispatchedKeys, $period, $allocationId, $categoryName, 'exceeded', $utilPct, $actual, $effective);
                }

                continue;
            }

            if ($effective->isPositive() && $utilPct->isGreaterThanOrEqualTo($threshold)) {
                $warningCount++;
                $alerts[] = [
                    'allocation_id' => $allocationId,
                    'category_id' => $row['category_id'],
                    'category_name' => $categoryName,
                    'alert_level' => 'warning',
                    'severity' => 'warning',
                    'utilization_percent' => $utilPct->__toString(),
                    'alert_threshold_percent' => (int) $row['alert_threshold_percent'],
                    'actual_spent' => $actual->__toString(),
                    'effective_budget' => $effective->__toString(),
                    'overrun_amount' => '0.0000',
                    'projected_end_spend' => null,
                    'message' => sprintf('%s is at %s%% of its budget (threshold %d%%).', $categoryName, $utilPct->__toString(), (int) $row['alert_threshold_percent']),
                ];

                if ($dispatchEvents) {
                    $this->dispatchOnce($dispatchedKeys, $period, $allocationId, $categoryName, 'warning', $utilPct, $actual, $effective);
                }
            }

            // Burn-rate pace check — NEVER fires on Days 1-4 to avoid early-period false alarms
            if ($paceActive && $totalDays > $daysElapsed && $effective->isPositive() && $actual->isPositive()) {
                $projectedEndSpend = $actual
                    ->dividedBy((string) $daysElapsed, 6, RoundingMode::HalfUp)
                    ->multipliedBy((string) $totalDays)
                    ->toScale(4, RoundingMode::HalfUp);

                if ($projectedEndSpend->isGreaterThan($effective)) {
                    $paceCount++;
                    $projectedOverrun = $projectedEndSpend->minus($effective)->toScale(4, RoundingMode::HalfUp);
                    $alerts[] = [
                        'allocation_id' => $allocationId,
                        'category_id' => $row['category_id'],
                        'category_name' => $categoryName,
                        'alert_level' => 'pace_warning',
                        'severity' => 'warning',
                        'utilization_percent' => $utilPct->__toString(),
                        'alert_threshold_percent' => (int) $row['alert_threshold_percent'],
                        'actual_spent' => $actual->__toString(),
                        'effective_budget' => $effective->__toString(),
                        'overrun_amount' => $projectedOverrun->__toString(),
                        'projected_end_spend' => $projectedEndSpend->__toString(),
                        'message' => sprintf(
                            'At current pace (day %d of %d), %s is projected to reach %s vs budget %s.',
                            $daysElapsed,
                            $totalDays,
                            $categoryName,
                            $projectedEndSpend->__toString(),
                            $effective->__toString(),
                        ),
                    ];

                    if ($dispatchEvents) {
                        $this->dispatchOnce($dispatchedKeys, $period, $allocationId, $categoryName, 'pace_warning', $utilPct, $actual, $effective);
                    }
                }
            }
        }

        // Order: exceeded -> warning -> pace_warning
        $order = ['exceeded' => 0, 'warning' => 1, 'pace_warning' => 2];
        usort($alerts, static fn (array $a, array $b): int => $order[$a['alert_level']] <=> $order[$b['alert_level']]);

        return [
            'period_id' => $period->id,
            'budget_id' => $period->budget_id,
            'period_label' => $period->period_label,
            'currency_code' => $variance['currency_code'],
            'days_elapsed' => $daysElapsed,
            'total_days' => $totalDays,
            'pace_evaluation_active' => $paceActive,
            'alert_counts' => [
                'total' => count($alerts),
                'exceeded' => $exceededCount,
                'warning' => $warningCount,
                'pace_warning' => $paceCount,
            ],
            'alerts' => $alerts,
            'savings_fulfillment' => [
                'planned_total' => $savingsPlannedTotal->__toString(),
                'allocations_count' => count($savingsItems),
                'items' => $savingsItems,
            ],
        ];
    }

    /**
     * @param  array<string, bool>  $dispatchedKeys
     */
    private function dispatchOnce(
        array &$dispatchedKeys,
        BudgetPeriod $period,
        int $allocationId,
        string $categoryName,
        string $alertLevel,
        BigDecimal $utilPct,
        BigDecimal $actual,
        BigDecimal $effective,
    ): void {
        $key = $allocationId.':'.$alertLevel;
        if (isset($dispatchedKeys[$key])) {
            return;
        }
        $dispatchedKeys[$key] = true;

        BudgetThresholdCrossed::dispatch(
            $period->user_id,
            $period->id,
            $allocationId,
            $categoryName,
            $alertLevel,
            $utilPct->__toString(),
            $actual->__toString(),
            $effective->__toString(),
        );
    }
}
