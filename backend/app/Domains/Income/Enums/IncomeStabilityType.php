<?php

declare(strict_types=1);

namespace App\Domains\Income\Enums;

enum IncomeStabilityType: string
{
    case FIXED = 'fixed';
    case VARIABLE = 'variable';
    case MIXED = 'mixed';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
