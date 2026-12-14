<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Enums;

enum SubscriptionBillingCycle: string
{
    case WEEKLY = 'weekly';
    case BIWEEKLY = 'biweekly';
    case MONTHLY = 'monthly';
    case QUARTERLY = 'quarterly';
    case SEMI_ANNUAL = 'semi_annual';
    case ANNUAL = 'annual';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }

    public function annualMultiplier(): int
    {
        return match ($this) {
            self::WEEKLY => 52,
            self::BIWEEKLY => 26,
            self::MONTHLY => 12,
            self::QUARTERLY => 4,
            self::SEMI_ANNUAL => 2,
            self::ANNUAL => 1,
        };
    }
}
