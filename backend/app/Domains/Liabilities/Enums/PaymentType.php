<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Enums;

enum PaymentType: string
{
    case REGULAR = 'regular';
    case PARTIAL = 'partial';
    case ADVANCE_PRINCIPAL = 'advance_principal';
    case INTEREST_ONLY = 'interest_only';
    case LATE_FEE = 'late_fee';
    case EARLY_SETTLEMENT = 'early_settlement';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
