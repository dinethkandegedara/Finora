<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Enums;

enum DayCountBasis: string
{
    case ACT_365 = 'act_365';
    case ACT_360 = 'act_360';
    case D30_360 = '30_360';
    case WHOLE_MONTHS = 'whole_months';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
