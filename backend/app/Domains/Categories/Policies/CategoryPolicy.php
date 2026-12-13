<?php

declare(strict_types=1);

namespace App\Domains\Categories\Policies;

use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;

class CategoryPolicy
{
    public function view(User $user, Category $category): bool
    {
        return $user->id === $category->user_id;
    }

    public function update(User $user, Category $category): bool
    {
        return $user->id === $category->user_id;
    }

    public function archive(User $user, Category $category): bool
    {
        return $user->id === $category->user_id;
    }

    public function merge(User $user, Category $category): bool
    {
        return $user->id === $category->user_id;
    }
}
