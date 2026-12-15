<?php

declare(strict_types=1);

namespace App\Domains\Goals\Services;

use App\Domains\Goals\Enums\GoalStatus;
use App\Domains\Goals\Events\GoalMilestoneReached;
use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Goals\Models\GoalMilestone;
use App\Domains\Identity\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GoalMilestoneService
{
    public function evaluate(FinancialGoal $goal): void
    {
        $current = BigDecimal::of($goal->current_amount)->toScale(4, RoundingMode::HalfUp);
        $milestones = GoalMilestone::query()->where('financial_goal_id', $goal->id)->get();

        foreach ($milestones as $milestone) {
            $reached = $current->isGreaterThanOrEqualTo(BigDecimal::of($milestone->target_amount));
            if ($reached && ! $milestone->is_reached) {
                $milestone->is_reached = true;
                $milestone->reached_at = now();
                $milestone->save();
                GoalMilestoneReached::dispatch($goal, $milestone);
            } elseif (! $reached && $milestone->is_reached) {
                $milestone->is_reached = false;
                $milestone->reached_at = null;
                $milestone->save();
            }
        }
    }

    /**
     * @param  array{title: string, target_amount: string|int|float}  $data
     */
    public function createCustomMilestone(User $user, FinancialGoal $goal, array $data): GoalMilestone
    {
        $target = BigDecimal::of((string) $data['target_amount'])->toScale(4, RoundingMode::HalfUp);
        $goalTarget = BigDecimal::of($goal->target_amount)->toScale(4, RoundingMode::HalfUp);

        if (! $target->isPositive() || $target->isGreaterThan($goalTarget)) {
            throw ValidationException::withMessages([
                'target_amount' => ['Milestone target must be greater than 0 and not exceed the goal target amount.'],
            ]);
        }

        $pct = $goalTarget->isPositive()
            ? $target->multipliedBy(100)->dividedBy($goalTarget, 2, RoundingMode::HalfUp)->__toString()
            : null;

        $milestone = GoalMilestone::query()->create([
            'user_id' => $user->id,
            'financial_goal_id' => $goal->id,
            'title' => (string) $data['title'],
            'target_amount' => $target->__toString(),
            'target_percent' => $pct,
            'is_reached' => false,
            'is_system_default' => false,
        ]);

        $this->evaluate($goal);

        return $milestone->fresh() ?? $milestone;
    }

    /**
     * Adjust goal target amount, target date, priority, or planned monthly contribution,
     * recalculating system milestones and reopening completed goals if target increases.
     *
     * @param  array<string, mixed>  $data
     */
    public function adjustGoal(FinancialGoal $goal, array $data): FinancialGoal
    {
        return DB::transaction(function () use ($goal, $data): FinancialGoal {
            $newTarget = isset($data['target_amount'])
                ? BigDecimal::of((string) $data['target_amount'])->toScale(4, RoundingMode::HalfUp)->__toString()
                : $goal->target_amount;

            $goal->target_amount = $newTarget;
            if (array_key_exists('target_date', $data)) {
                $goal->target_date = $data['target_date'] !== null ? (string) $data['target_date'] : null;
            }
            if (isset($data['priority'])) {
                $goal->priority = (int) $data['priority'];
            }
            if (array_key_exists('planned_monthly_contribution', $data)) {
                $goal->planned_monthly_contribution = $data['planned_monthly_contribution'] !== null
                    ? BigDecimal::of((string) $data['planned_monthly_contribution'])->toScale(4, RoundingMode::HalfUp)->__toString()
                    : null;
            }

            $current = BigDecimal::of($goal->current_amount);
            $targetDec = BigDecimal::of($newTarget);

            if ($current->isGreaterThanOrEqualTo($targetDec)) {
                $goal->status = GoalStatus::Completed;
                $goal->completed_at = $goal->completed_at ?? now();
            } elseif ($goal->status === GoalStatus::Completed) {
                $goal->status = GoalStatus::Active;
                $goal->completed_at = null;
            }
            $goal->save();

            // Recalculate system default percentage milestones (25%, 50%, 75%, 100%)
            $systemMilestones = GoalMilestone::query()
                ->where('financial_goal_id', $goal->id)
                ->where('is_system_default', true)
                ->get();

            foreach ($systemMilestones as $m) {
                if ($m->target_percent !== null) {
                    $m->target_amount = $targetDec
                        ->multipliedBy($m->target_percent)
                        ->dividedBy(100, 4, RoundingMode::HalfUp)
                        ->__toString();
                    $m->save();
                }
            }

            $this->evaluate($goal);

            return $goal->fresh(['milestones', 'fundingAccounts.financialAccount']) ?? $goal;
        });
    }
}
