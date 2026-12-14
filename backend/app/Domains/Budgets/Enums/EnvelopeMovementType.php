<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Enums;

enum EnvelopeMovementType: string
{
    case FUND = 'fund';
    case REALLOCATE_IN = 'reallocate_in';
    case REALLOCATE_OUT = 'reallocate_out';
    case SPEND_SYNC = 'spend_sync';
    case ROLLOVER = 'rollover';
    case RELEASE = 'release';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
