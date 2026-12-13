<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Policies;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Identity\Models\User;

class FinancialAccountPolicy
{
    public function view(User $user, FinancialAccount $account): bool
    {
        return $user->id === $account->user_id;
    }

    public function update(User $user, FinancialAccount $account): bool
    {
        return $user->id === $account->user_id;
    }

    public function archive(User $user, FinancialAccount $account): bool
    {
        return $user->id === $account->user_id;
    }

    public function reconcile(User $user, FinancialAccount $account): bool
    {
        return $user->id === $account->user_id;
    }

    public function transfer(User $user, FinancialAccount $account): bool
    {
        return $user->id === $account->user_id;
    }

    public function delete(User $user, FinancialAccount $account): bool
    {
        return $user->id === $account->user_id;
    }
}
