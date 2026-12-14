<?php

declare(strict_types=1);

namespace App\Domains\Income\Enums;

enum PayCadence: string
{
    case WEEKLY = 'weekly';
    case BIWEEKLY = 'biweekly';
    case SEMI_MONTHLY = 'semi_monthly';
    case MONTHLY = 'monthly';
    case QUARTERLY = 'quarterly';
    case ANNUAL = 'annual';
    case IRREGULAR = 'irregular';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
