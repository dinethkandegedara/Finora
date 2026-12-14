<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Enums;

enum SpendingLimitScope: string
{
    case CATEGORY = 'category';
    case MERCHANT = 'merchant';
    case TOTAL_DISCRETIONARY = 'total_discretionary';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
