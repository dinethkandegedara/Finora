<?php

declare(strict_types=1);

namespace App\Domains\Income\Enums;

enum DeductionType: string
{
    case TAX = 'tax';
    case PENSION_RETIREMENT = 'pension_retirement';
    case INSURANCE = 'insurance';
    case PLATFORM_COMMISSION = 'platform_commission';
    case UNION_FEE = 'union_fee';
    case LOAN_WITHHOLDING = 'loan_withholding';
    case OTHER = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
