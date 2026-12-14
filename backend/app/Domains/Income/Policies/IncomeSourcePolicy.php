<?php

declare(strict_types=1);

namespace App\Domains\Income\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Income\Models\IncomeSource;

class IncomeSourcePolicy
{
    public function view(User $user, IncomeSource $source): bool
    {
        return $source->user_id === $user->id;
    }

    public function update(User $user, IncomeSource $source): bool
    {
        return $source->user_id === $user->id;
    }

    public function delete(User $user, IncomeSource $source): bool
    {
        return $source->user_id === $user->id;
    }
}
