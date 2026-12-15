<?php

declare(strict_types=1);

namespace App\Domains\Assets\Enums;

enum ValuationMethod: string
{
    case ACQUISITION = 'acquisition';
    case MANUAL = 'manual';
    case STRAIGHT_LINE = 'straight_line';
    case DECLINING_BALANCE = 'declining_balance';
    case MARKET_QUOTE = 'market_quote';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
