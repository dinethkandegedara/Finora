<?php

declare(strict_types=1);

namespace App\Domains\Identity\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\UserSession;

class UserSessionPolicy
{
    public function view(User $user, UserSession $session): bool
    {
        return $user->id === $session->user_id;
    }

    public function delete(User $user, UserSession $session): bool
    {
        return $user->id === $session->user_id;
    }
}
