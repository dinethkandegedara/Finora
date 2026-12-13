<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Models\JournalEntry;

class JournalEntryPolicy
{
    public function view(User $user, JournalEntry $entry): bool
    {
        return $user->id === $entry->user_id;
    }
}
