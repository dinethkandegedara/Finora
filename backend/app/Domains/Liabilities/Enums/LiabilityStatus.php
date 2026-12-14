<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Enums;

enum LiabilityStatus: string
{
    case ACTIVE = 'active';
    case PAID_OFF = 'paid_off';
    case DEFAULTED = 'defaulted';
    case SETTLED_EARLY = 'settled_early';
    case FORFEITED = 'forfeited';
    case CLOSED = 'closed';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
