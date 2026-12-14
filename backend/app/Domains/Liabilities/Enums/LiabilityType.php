<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Enums;

enum LiabilityType: string
{
    case PERSONAL_LOAN = 'personal_loan';
    case VEHICLE_LEASE = 'vehicle_lease';
    case GOLD_PAWN = 'gold_pawn';
    case CREDIT_CARD = 'credit_card';
    case BORROWED_MONEY = 'borrowed_money';
    case MORTGAGE = 'mortgage';
    case BUSINESS_PERSONAL_LIABILITY = 'business_personal_liability';
    case CUSTOM = 'custom';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
