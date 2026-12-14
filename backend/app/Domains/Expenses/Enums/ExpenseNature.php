<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Enums;

enum ExpenseNature: string
{
    case FIXED = 'fixed';
    case VARIABLE = 'variable';
    case DISCRETIONARY = 'discretionary';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
