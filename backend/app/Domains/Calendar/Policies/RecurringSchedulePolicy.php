<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Policies;

use App\Domains\Calendar\Models\RecurringSchedule;
use App\Domains\Calendar\Models\ScheduleOccurrence;
use App\Domains\Identity\Models\User;

final class RecurringSchedulePolicy
{
    public function view(User $user, RecurringSchedule|ScheduleOccurrence $record): bool
    {
        return $user->id === $record->user_id;
    }

    public function update(User $user, RecurringSchedule|ScheduleOccurrence $record): bool
    {
        return $user->id === $record->user_id;
    }

    public function delete(User $user, RecurringSchedule|ScheduleOccurrence $record): bool
    {
        return $user->id === $record->user_id;
    }
}
