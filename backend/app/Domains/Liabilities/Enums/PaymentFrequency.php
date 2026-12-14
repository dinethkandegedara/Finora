<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Enums;

enum PaymentFrequency: string
{
    case WEEKLY = 'weekly';
    case BIWEEKLY = 'biweekly';
    case MONTHLY = 'monthly';
    case QUARTERLY = 'quarterly';
    case MATURITY_BULLET = 'maturity_bullet';
    case IRREGULAR = 'irregular';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
