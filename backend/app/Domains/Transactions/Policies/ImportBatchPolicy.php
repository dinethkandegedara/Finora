<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Policies;

use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Models\ImportBatch;

class ImportBatchPolicy
{
    public function view(User $user, ImportBatch $batch): bool
    {
        return $user->id === $batch->user_id;
    }

    public function update(User $user, ImportBatch $batch): bool
    {
        return $user->id === $batch->user_id;
    }
}
