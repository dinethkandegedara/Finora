<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Enums;

enum ScheduleDirection: string
{
    case Inflow = 'inflow';
    case Outflow = 'outflow';
    case NeutralReminder = 'neutral_reminder';
}
