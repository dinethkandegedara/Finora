<?php

declare(strict_types=1);

namespace App\Domains\Assets\Policies;

use App\Domains\Assets\Models\Asset;
use App\Domains\Identity\Models\User;

class AssetPolicy
{
    public function view(User $user, Asset $asset): bool
    {
        return $asset->user_id === $user->id;
    }

    public function update(User $user, Asset $asset): bool
    {
        return $asset->user_id === $user->id;
    }

    public function delete(User $user, Asset $asset): bool
    {
        return $asset->user_id === $user->id;
    }
}
