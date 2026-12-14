<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Contracts;

use App\Domains\Identity\Models\User;

interface EarmarkedGoalsTotalContract
{
    public function totalBase(User $user): string;
}
