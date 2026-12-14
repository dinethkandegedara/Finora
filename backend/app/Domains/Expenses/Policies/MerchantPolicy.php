<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Policies;

use App\Domains\Expenses\Models\Merchant;
use App\Domains\Identity\Models\User;

class MerchantPolicy
{
    public function view(User $user, Merchant $merchant): bool
    {
        return $merchant->user_id === $user->id;
    }

    public function update(User $user, Merchant $merchant): bool
    {
        return $merchant->user_id === $user->id;
    }

    public function delete(User $user, Merchant $merchant): bool
    {
        return $merchant->user_id === $user->id;
    }
}
