<?php

declare(strict_types=1);

namespace App\Domains\Reports\Enums;

enum DateRangePreset: string
{
    case ThisMonth = 'this_month';
    case LastMonth = 'last_month';
    case ThisQuarter = 'this_quarter';
    case ThisCalendarYear = 'this_calendar_year';
    case ThisFinancialYear = 'this_financial_year';
    case LastFinancialYear = 'last_financial_year';
    case Last30Days = 'last_30_days';
    case Last90Days = 'last_90_days';
    case Last12Months = 'last_12_months';
    case Custom = 'custom';
}
