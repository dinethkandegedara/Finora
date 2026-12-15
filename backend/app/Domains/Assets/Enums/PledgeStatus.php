<?php

declare(strict_types=1);

namespace App\Domains\Assets\Enums;

enum PledgeStatus: string
{
    case FREE = 'free';
    case PLEDGED = 'pledged';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
