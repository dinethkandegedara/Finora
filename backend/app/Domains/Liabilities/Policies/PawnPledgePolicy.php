<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Models\PawnPledge;

class PawnPledgePolicy
{
    public function view(User $user, PawnPledge $pledge): bool
    {
        return $pledge->user_id === $user->id;
    }

    public function update(User $user, PawnPledge $pledge): bool
    {
        return $pledge->user_id === $user->id;
    }

    public function delete(User $user, PawnPledge $pledge): bool
    {
        return $pledge->user_id === $user->id;
    }
}
