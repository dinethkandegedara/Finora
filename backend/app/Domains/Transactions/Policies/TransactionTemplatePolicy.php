<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Models\TransactionTemplate;

class TransactionTemplatePolicy
{
    public function view(User $user, TransactionTemplate $template): bool
    {
        return $user->id === $template->user_id;
    }

    public function update(User $user, TransactionTemplate $template): bool
    {
        return $user->id === $template->user_id;
    }

    public function delete(User $user, TransactionTemplate $template): bool
    {
        return $user->id === $template->user_id;
    }
}
