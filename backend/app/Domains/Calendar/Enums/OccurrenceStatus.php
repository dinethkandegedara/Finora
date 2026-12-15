<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Enums;

enum OccurrenceStatus: string
{
    case Upcoming = 'upcoming';
    case Due = 'due';
    case Overdue = 'overdue';
    case Completed = 'completed';
    case Skipped = 'skipped';
    case Cancelled = 'cancelled';
}
