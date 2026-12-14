<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Enums;

enum AllocationGroup: string
{
    case NEEDS = 'needs';
    case WANTS = 'wants';
    case SAVINGS = 'savings';
    case EMERGENCY = 'emergency';
    case DEBT = 'debt';
    case FLEXIBLE = 'flexible';
    case OTHER = 'other';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
