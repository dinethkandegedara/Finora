<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Contracts;

use App\Domains\Identity\Models\User;

class NullEarmarkedGoalsTotal implements EarmarkedGoalsTotalContract
{
    public function totalBase(User $user): string
    {
        return '0.0000';
    }
}
