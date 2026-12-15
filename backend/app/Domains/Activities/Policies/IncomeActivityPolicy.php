<?php

declare(strict_types=1);

namespace App\Domains\Activities\Policies;

use App\Domains\Activities\Models\IncomeActivity;
use App\Domains\Identity\Models\User;

final class IncomeActivityPolicy
{
    public function view(User $user, IncomeActivity $activity): bool
    {
        return $user->id === $activity->user_id;
    }

    public function update(User $user, IncomeActivity $activity): bool
    {
        return $user->id === $activity->user_id;
    }

    public function delete(User $user, IncomeActivity $activity): bool
    {
        return $user->id === $activity->user_id;
    }
}
