<?php

declare(strict_types=1);

namespace App\Domains\Categories\Policies;

use App\Domains\Categories\Models\CategorizationRule;
use App\Domains\Identity\Models\User;

class CategorizationRulePolicy
{
    public function view(User $user, CategorizationRule $rule): bool
    {
        return $user->id === $rule->user_id;
    }

    public function update(User $user, CategorizationRule $rule): bool
    {
        return $user->id === $rule->user_id;
    }

    public function delete(User $user, CategorizationRule $rule): bool
    {
        return $user->id === $rule->user_id;
    }
}
