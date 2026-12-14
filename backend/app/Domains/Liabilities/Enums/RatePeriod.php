<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Enums;

enum RatePeriod: string
{
    case ANNUAL = 'annual';
    case MONTHLY = 'monthly';
    case DAILY = 'daily';
    case FLAT_TERM = 'flat_term';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
