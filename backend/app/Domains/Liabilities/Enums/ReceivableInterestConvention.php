<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Enums;

enum ReceivableInterestConvention: string
{
    case NONE = 'none';
    case SIMPLE = 'simple';
    case MONTHLY_ACCRUAL = 'monthly_accrual';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
