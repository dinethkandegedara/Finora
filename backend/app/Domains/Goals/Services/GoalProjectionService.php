<?php

declare(strict_types=1);

namespace App\Domains\Goals\Services;

use App\Domains\Goals\Enums\GoalContributionType;
use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Goals\Models\GoalContribution;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

final class GoalProjectionService
{
    /**
     * Pure read-only deterministic goal pace & completion date projection.
     *
     * @return array<string, mixed>
     */
    public function project(FinancialGoal $goal, ?string $simulatedMonthly = null): array
    {
        $target = BigDecimal::of($goal->target_amount)->toScale(4, RoundingMode::HalfUp);
        $current = BigDecimal::of($goal->current_amount)->toScale(4, RoundingMode::HalfUp);
        $remaining = $target->minus($current)->toScale(4, RoundingMode::HalfUp);
        if ($remaining->isNegative()) {
            $remaining = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        }

        $progressPercent = $target->isPositive()
            ? $current->multipliedBy(100)->dividedBy($target, 2, RoundingMode::HalfUp)
            : BigDecimal::zero()->toScale(2, RoundingMode::HalfUp);
        if ($progressPercent->isGreaterThan(BigDecimal::of('100'))) {
            $progressPercent = BigDecimal::of('100.00');
        }

        $today = CarbonImmutable::today();
        $monthsRemaining = null;
        $requiredMonthly = null;
        $requiredWeekly = null;

        if ($goal->target_date !== null) {
            $targetDate = CarbonImmutable::createFromFormat('!Y-m-d', substr($goal->target_date, 0, 10), 'UTC');
            if ($targetDate !== null) {
                $diffMonths = (int) max(1, ceil($today->diffInDays($targetDate, false) / 30.4375));
                $monthsRemaining = $diffMonths;
                $requiredMonthly = $remaining->isZero()
                    ? '0.0000'
                    : $remaining->dividedBy($diffMonths, 2, RoundingMode::Ceiling)->toScale(4, RoundingMode::HalfUp)->__toString();
                $weeksRemaining = max(1, (int) ceil($today->diffInDays($targetDate, false) / 7));
                $requiredWeekly = $remaining->isZero()
                    ? '0.0000'
                    : $remaining->dividedBy($weeksRemaining, 2, RoundingMode::Ceiling)->toScale(4, RoundingMode::HalfUp)->__toString();
            }
        }

        // Historical net monthly pace over last 3 months
        $cutoff = $today->subMonths(3)->format('Y-m-d');
        $recentContribs = GoalContribution::query()
            ->withoutTenantScope()
            ->where('financial_goal_id', $goal->id)
            ->where('contribution_date', '>=', $cutoff)
            ->get();

        $netRecent = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        foreach ($recentContribs as $c) {
            $amt = BigDecimal::of($c->amount);
            if ($c->contribution_type === GoalContributionType::Release) {
                $netRecent = $netRecent->minus($amt);
            } else {
                $netRecent = $netRecent->plus($amt);
            }
        }

        $historicalPace = $netRecent->isPositive()
            ? $netRecent->dividedBy(3, 4, RoundingMode::HalfUp)
            : ($goal->planned_monthly_contribution !== null
                ? BigDecimal::of($goal->planned_monthly_contribution)->toScale(4, RoundingMode::HalfUp)
                : BigDecimal::zero()->toScale(4, RoundingMode::HalfUp));

        $effectivePace = $simulatedMonthly !== null
            ? BigDecimal::of($simulatedMonthly)->toScale(4, RoundingMode::HalfUp)
            : $historicalPace;

        if ($remaining->isZero()) {
            return [
                'goal_id' => $goal->id,
                'currency_code' => $goal->currency_code,
                'target_amount' => $target->__toString(),
                'current_amount' => $current->__toString(),
                'remaining_amount' => '0.0000',
                'progress_percent' => '100.00',
                'months_remaining' => $monthsRemaining,
                'required_monthly_contribution' => '0.0000',
                'required_weekly_contribution' => '0.0000',
                'historical_monthly_pace' => $historicalPace->__toString(),
                'effective_monthly_pace' => $effectivePace->__toString(),
                'projected_months_to_complete' => 0,
                'projected_completion_date' => $today->format('Y-m-d'),
                'pace_status' => 'completed',
                'monthly_shortfall' => '0.0000',
            ];
        }

        if (! $effectivePace->isPositive()) {
            return [
                'goal_id' => $goal->id,
                'currency_code' => $goal->currency_code,
                'target_amount' => $target->__toString(),
                'current_amount' => $current->__toString(),
                'remaining_amount' => $remaining->__toString(),
                'progress_percent' => $progressPercent->__toString(),
                'months_remaining' => $monthsRemaining,
                'required_monthly_contribution' => $requiredMonthly,
                'required_weekly_contribution' => $requiredWeekly,
                'historical_monthly_pace' => $historicalPace->__toString(),
                'effective_monthly_pace' => '0.0000',
                'projected_months_to_complete' => null,
                'projected_completion_date' => null,
                'pace_status' => 'stalled',
                'monthly_shortfall' => $requiredMonthly ?? '0.0000',
            ];
        }

        $projectedMonths = (int) $remaining->dividedBy($effectivePace, 0, RoundingMode::Ceiling)->toInt();
        $projectedDate = $today->addMonths(min(600, max(1, $projectedMonths)))->format('Y-m-d');

        $paceStatus = 'on_track';
        $monthlyShortfall = '0.0000';

        if ($requiredMonthly !== null) {
            $req = BigDecimal::of($requiredMonthly);
            if ($effectivePace->isLessThan($req)) {
                $paceStatus = 'behind_schedule';
                $monthlyShortfall = $req->minus($effectivePace)->toScale(4, RoundingMode::HalfUp)->__toString();
            } elseif ($effectivePace->isGreaterThan($req->multipliedBy('1.10'))) {
                $paceStatus = 'ahead_of_schedule';
            }
        }

        return [
            'goal_id' => $goal->id,
            'currency_code' => $goal->currency_code,
            'target_amount' => $target->__toString(),
            'current_amount' => $current->__toString(),
            'remaining_amount' => $remaining->__toString(),
            'progress_percent' => $progressPercent->__toString(),
            'months_remaining' => $monthsRemaining,
            'required_monthly_contribution' => $requiredMonthly,
            'required_weekly_contribution' => $requiredWeekly,
            'historical_monthly_pace' => $historicalPace->__toString(),
            'effective_monthly_pace' => $effectivePace->__toString(),
            'projected_months_to_complete' => $projectedMonths,
            'projected_completion_date' => $projectedDate,
            'pace_status' => $paceStatus,
            'monthly_shortfall' => $monthlyShortfall,
        ];
    }
}
