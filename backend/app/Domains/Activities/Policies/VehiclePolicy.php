<?php

declare(strict_types=1);

namespace App\Domains\Activities\Policies;

use App\Domains\Activities\Models\Vehicle;
use App\Domains\Identity\Models\User;

final class VehiclePolicy
{
    public function view(User $user, Vehicle $vehicle): bool
    {
        return $user->id === $vehicle->user_id;
    }

    public function update(User $user, Vehicle $vehicle): bool
    {
        return $user->id === $vehicle->user_id;
    }
}
