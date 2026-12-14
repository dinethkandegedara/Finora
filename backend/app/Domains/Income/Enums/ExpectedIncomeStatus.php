<?php

declare(strict_types=1);

namespace App\Domains\Income\Enums;

enum ExpectedIncomeStatus: string
{
    case EXPECTED = 'expected';
    case PARTIALLY_RECEIVED = 'partially_received';
    case RECEIVED = 'received';
    case OVERDUE = 'overdue';
    case CANCELLED = 'cancelled';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
