<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Models\Liability;

class LiabilityPolicy
{
    public function view(User $user, Liability $liability): bool
    {
        return $liability->user_id === $user->id;
    }

    public function update(User $user, Liability $liability): bool
    {
        return $liability->user_id === $user->id;
    }

    public function delete(User $user, Liability $liability): bool
    {
        return $liability->user_id === $user->id;
    }
}
