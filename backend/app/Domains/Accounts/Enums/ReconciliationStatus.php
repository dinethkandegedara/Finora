<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Enums;

enum ReconciliationStatus: string
{
    case IN_PROGRESS = 'in_progress';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';
}
