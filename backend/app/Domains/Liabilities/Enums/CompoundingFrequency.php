<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Enums;

enum CompoundingFrequency: string
{
    case NONE = 'none';
    case DAILY = 'daily';
    case MONTHLY = 'monthly';
    case QUARTERLY = 'quarterly';
    case ANNUAL = 'annual';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
