<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Enums;

enum ScheduleStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Ended = 'ended';
    case Cancelled = 'cancelled';
}
