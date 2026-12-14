<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Enums;

enum RolloverMode: string
{
    case RESET = 'reset';
    case CARRY_POSITIVE = 'carry_positive';
    case CARRY_BOTH = 'carry_both';
    case SWEEP_TO_SAVINGS = 'sweep_to_savings';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
