<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Enums;

enum BudgetMethodology: string
{
    case CATEGORY = 'category';
    case ZERO_BASED = 'zero_based';
    case ENVELOPE = 'envelope';
    case PERCENTAGE = 'percentage';
    case FLEXIBLE = 'flexible';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
