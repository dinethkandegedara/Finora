<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Enums;

enum SharedSplitStatus: string
{
    case PENDING = 'pending';
    case PARTIAL = 'partial';
    case SETTLED = 'settled';
    case FORGIVEN = 'forgiven';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
