<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Enums;

enum PawnRedemptionStatus: string
{
    case ACTIVE = 'active';
    case RENEWED = 'renewed';
    case REDEEMED = 'redeemed';
    case FORFEITED = 'forfeited';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
