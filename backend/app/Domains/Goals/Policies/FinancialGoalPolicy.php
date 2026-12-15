<?php

declare(strict_types=1);

namespace App\Domains\Goals\Policies;

use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Identity\Models\User;

final class FinancialGoalPolicy
{
    public function view(User $user, FinancialGoal $goal): bool
    {
        return $user->id === $goal->user_id;
    }

    public function update(User $user, FinancialGoal $goal): bool
    {
        return $user->id === $goal->user_id;
    }

    public function delete(User $user, FinancialGoal $goal): bool
    {
        return $user->id === $goal->user_id;
    }
}
