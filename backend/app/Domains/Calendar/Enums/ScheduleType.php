<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Enums;

enum ScheduleType: string
{
    case RecurringIncome = 'recurring_income';
    case RecurringExpense = 'recurring_expense';
    case LoanInstallment = 'loan_installment';
    case InterestPayment = 'interest_payment';
    case Rent = 'rent';
    case UtilityBill = 'utility_bill';
    case Subscription = 'subscription';
    case Insurance = 'insurance';
    case Tax = 'tax';
    case Licensing = 'licensing';
    case Renewal = 'renewal';
    case Maturity = 'maturity';
    case OneTimeEvent = 'one_time_event';
}
