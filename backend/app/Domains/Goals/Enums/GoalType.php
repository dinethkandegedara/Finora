<?php

declare(strict_types=1);

namespace App\Domains\Goals\Enums;

enum GoalType: string
{
    case EmergencyFund = 'emergency_fund';
    case ShortTermSavings = 'short_term_savings';
    case LongTermSavings = 'long_term_savings';
    case Purchase = 'purchase';
    case Education = 'education';
    case Vehicle = 'vehicle';
    case Property = 'property';
    case Retirement = 'retirement';
    case DebtFree = 'debt_free';
}
