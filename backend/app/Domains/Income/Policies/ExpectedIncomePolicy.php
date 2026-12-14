<?php

declare(strict_types=1);

namespace App\Domains\Income\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Income\Models\ExpectedIncome;

class ExpectedIncomePolicy
{
    public function view(User $user, ExpectedIncome $expectedIncome): bool
    {
        return $expectedIncome->user_id === $user->id;
    }

    public function update(User $user, ExpectedIncome $expectedIncome): bool
    {
        return $expectedIncome->user_id === $user->id;
    }

    public function delete(User $user, ExpectedIncome $expectedIncome): bool
    {
        return $expectedIncome->user_id === $user->id;
    }
}
