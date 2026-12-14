<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Enums;

enum PrepaymentMode: string
{
    case REDUCE_TERM = 'reduce_term';
    case RECAST_INSTALLMENT = 'recast_installment';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
