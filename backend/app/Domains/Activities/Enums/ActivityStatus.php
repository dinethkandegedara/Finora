<?php

declare(strict_types=1);

namespace App\Domains\Activities\Enums;

enum ActivityStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Archived = 'archived';
}
