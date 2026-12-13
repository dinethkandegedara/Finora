<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Models\Transaction;

class TransactionPolicy
{
    public function view(User $user, Transaction $transaction): bool
    {
        return $user->id === $transaction->user_id;
    }

    public function update(User $user, Transaction $transaction): bool
    {
        return $user->id === $transaction->user_id;
    }

    public function void(User $user, Transaction $transaction): bool
    {
        return $user->id === $transaction->user_id;
    }
}
