<?php

declare(strict_types=1);

namespace App\Domains\Categories\Policies;

use App\Domains\Categories\Models\Tag;
use App\Domains\Identity\Models\User;

class TagPolicy
{
    public function view(User $user, Tag $tag): bool
    {
        return $user->id === $tag->user_id;
    }

    public function update(User $user, Tag $tag): bool
    {
        return $user->id === $tag->user_id;
    }

    public function delete(User $user, Tag $tag): bool
    {
        return $user->id === $tag->user_id;
    }
}
