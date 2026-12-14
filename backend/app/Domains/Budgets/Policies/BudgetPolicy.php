<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Policies;

use App\Domains\Budgets\Models\Budget;
use App\Domains\Identity\Models\User;

class BudgetPolicy
{
    public function view(User $user, Budget $budget): bool
    {
        return $budget->user_id === $user->id;
    }

    public function update(User $user, Budget $budget): bool
    {
        return $budget->user_id === $user->id;
    }

    public function delete(User $user, Budget $budget): bool
    {
        return $budget->user_id === $user->id;
    }
}
