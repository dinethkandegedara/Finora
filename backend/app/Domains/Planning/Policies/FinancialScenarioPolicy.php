<?php

declare(strict_types=1);

namespace App\Domains\Planning\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Planning\Models\FinancialScenario;

final class FinancialScenarioPolicy
{
    public function view(User $user, FinancialScenario $scenario): bool
    {
        return $user->id === $scenario->user_id;
    }

    public function delete(User $user, FinancialScenario $scenario): bool
    {
        return $user->id === $scenario->user_id;
    }
}
