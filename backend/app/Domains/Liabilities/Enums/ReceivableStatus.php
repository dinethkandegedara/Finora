<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Enums;

enum ReceivableStatus: string
{
    case ACTIVE = 'active';
    case PARTIAL = 'partial';
    case REPAID = 'repaid';
    case WRITTEN_OFF = 'written_off';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
