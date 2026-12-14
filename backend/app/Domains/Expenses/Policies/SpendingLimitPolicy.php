<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Policies;

use App\Domains\Expenses\Models\SpendingLimit;
use App\Domains\Identity\Models\User;

class SpendingLimitPolicy
{
    public function view(User $user, SpendingLimit $limit): bool
    {
        return $limit->user_id === $user->id;
    }

    public function update(User $user, SpendingLimit $limit): bool
    {
        return $limit->user_id === $user->id;
    }

    public function delete(User $user, SpendingLimit $limit): bool
    {
        return $limit->user_id === $user->id;
    }
}
