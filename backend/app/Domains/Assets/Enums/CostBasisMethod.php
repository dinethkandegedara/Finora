<?php

declare(strict_types=1);

namespace App\Domains\Assets\Enums;

enum CostBasisMethod: string
{
    case FIFO = 'fifo';
    case WEIGHTED_AVERAGE = 'weighted_average';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
