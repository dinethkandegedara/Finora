<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Models\DebtReceivable;

class DebtReceivablePolicy
{
    public function view(User $user, DebtReceivable $receivable): bool
    {
        return $receivable->user_id === $user->id;
    }

    public function update(User $user, DebtReceivable $receivable): bool
    {
        return $receivable->user_id === $user->id;
    }

    public function delete(User $user, DebtReceivable $receivable): bool
    {
        return $receivable->user_id === $user->id;
    }
}
