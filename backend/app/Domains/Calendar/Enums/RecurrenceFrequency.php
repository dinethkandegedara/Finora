<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Enums;

enum RecurrenceFrequency: string
{
    case Once = 'once';
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Biweekly = 'biweekly';
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case SemiAnnual = 'semi_annual';
    case Annual = 'annual';
    case CustomDays = 'custom_days';
    case CustomMonths = 'custom_months';
}
