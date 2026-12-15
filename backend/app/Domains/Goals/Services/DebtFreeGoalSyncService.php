<?php

declare(strict_types=1);

namespace App\Domains\Goals\Services;

use App\Domains\Goals\Enums\GoalStatus;
use App\Domains\Goals\Enums\GoalType;
use App\Domains\Goals\Models\FinancialGoal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class DebtFreeGoalSyncService
{
    /**
     * Dynamically reflect principal repaid on linked Module 08 Liability without double-counting earmarks.
     */
    public function syncGoal(FinancialGoal $goal): FinancialGoal
    {
        if ($goal->goal_type !== GoalType::DebtFree || $goal->linked_liability_id === null) {
            return $goal;
        }

        $liability = $goal->linkedLiability;
        if ($liability === null) {
            return $goal;
        }

        $original = BigDecimal::of($liability->principal_original)->toScale(4, RoundingMode::HalfUp);
        $outstanding = BigDecimal::of($liability->principal_outstanding)->toScale(4, RoundingMode::HalfUp);
        $repaid = $original->minus($outstanding)->toScale(4, RoundingMode::HalfUp);
        if ($repaid->isNegative()) {
            $repaid = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        }

        $goal->target_amount = $original->__toString();
        $goal->current_amount = $repaid->__toString();

        if ($outstanding->isZero() && $goal->status !== GoalStatus::Cancelled) {
            $goal->status = GoalStatus::Completed;
            $goal->completed_at = $goal->completed_at ?? now();
        }
        $goal->save();

        return $goal;
    }
}
