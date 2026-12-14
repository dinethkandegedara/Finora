<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Enums;

enum BudgetCadence: string
{
    case WEEKLY = 'weekly';
    case MONTHLY = 'monthly';
    case CUSTOM_CYCLE = 'custom_cycle';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
