<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Enums;

enum InterestConvention: string
{
    case SIMPLE = 'simple';
    case COMPOUND = 'compound';
    case FIXED_FEE = 'fixed_fee';
    case REDUCING_BALANCE = 'reducing_balance';
    case FLAT_RATE = 'flat_rate';
    case DAILY_ACCRUAL = 'daily_accrual';
    case MONTHLY_ACCRUAL = 'monthly_accrual';
    case ANNUAL_ACCRUAL = 'annual_accrual';
    case CUSTOM_TIERED = 'custom_tiered';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
