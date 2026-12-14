<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Enums;

enum ScheduleStatus: string
{
    case UPCOMING = 'upcoming';
    case DUE = 'due';
    case PARTIAL = 'partial';
    case PAID = 'paid';
    case OVERDUE = 'overdue';
    case WAIVED = 'waived';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
