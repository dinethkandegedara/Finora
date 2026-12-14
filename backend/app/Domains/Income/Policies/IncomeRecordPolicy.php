<?php

declare(strict_types=1);

namespace App\Domains\Income\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Income\Models\IncomeRecord;

class IncomeRecordPolicy
{
    public function view(User $user, IncomeRecord $record): bool
    {
        return $record->user_id === $user->id;
    }

    public function update(User $user, IncomeRecord $record): bool
    {
        return $record->user_id === $user->id;
    }

    public function delete(User $user, IncomeRecord $record): bool
    {
        return $record->user_id === $user->id;
    }
}
