<?php

declare(strict_types=1);

namespace App\Domains\Documents\Policies;

use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Identity\Models\User;

class FinancialDocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->id > 0;
    }

    public function view(User $user, FinancialDocument $document): bool
    {
        return $document->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->id > 0;
    }

    public function update(User $user, FinancialDocument $document): bool
    {
        return $document->user_id === $user->id;
    }

    public function delete(User $user, FinancialDocument $document): bool
    {
        return $document->user_id === $user->id;
    }
}
