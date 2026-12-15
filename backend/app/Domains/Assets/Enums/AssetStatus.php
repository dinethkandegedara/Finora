<?php

declare(strict_types=1);

namespace App\Domains\Assets\Enums;

enum AssetStatus: string
{
    case ACTIVE = 'active';
    case DISPOSED = 'disposed';
    case ARCHIVED = 'archived';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
