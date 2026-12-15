<?php

declare(strict_types=1);

namespace App\Domains\Goals\Enums;

enum GoalStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
