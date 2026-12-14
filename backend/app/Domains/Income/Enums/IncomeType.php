<?php

declare(strict_types=1);

namespace App\Domains\Income\Enums;

enum IncomeType: string
{
    case SALARY = 'salary';
    case FREELANCE = 'freelance';
    case BUSINESS = 'business';
    case GIG_WORK = 'gig_work';
    case COMMISSION = 'commission';
    case RENTAL = 'rental';
    case INVESTMENT = 'investment';
    case GIFT = 'gift';
    case OTHER = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
