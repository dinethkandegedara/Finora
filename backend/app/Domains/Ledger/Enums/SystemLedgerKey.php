<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Enums;

enum SystemLedgerKey: string
{
    case OPENING_BALANCE_EQUITY = 'opening_balance_equity';
    case RECONCILIATION_ADJUSTMENT_EQUITY = 'reconciliation_adjustment_equity';
    case SHARED_EXPENSE_RECEIVABLE = 'shared_expense_receivable';
    case MONEY_LENT_RECEIVABLE = 'money_lent_receivable';
    case TRANSFER_FEE_EXPENSE = 'transfer_fee_expense';
    case FX_REALIZED_VARIANCE = 'fx_realized_variance';
    case REALIZED_CAPITAL_GAIN = 'realized_capital_gain';
    case REALIZED_CAPITAL_LOSS = 'realized_capital_loss';
    case LOAN_INTEREST_EXPENSE = 'loan_interest_expense';
    case LATE_FEE_PENALTY_EXPENSE = 'late_fee_penalty_expense';

    public function code(): string
    {
        return match ($this) {
            self::OPENING_BALANCE_EQUITY => 'SYS-EQ-3001',
            self::RECONCILIATION_ADJUSTMENT_EQUITY => 'SYS-EQ-3002',
            self::SHARED_EXPENSE_RECEIVABLE => 'SYS-AS-1101',
            self::MONEY_LENT_RECEIVABLE => 'SYS-AS-1102',
            self::TRANSFER_FEE_EXPENSE => 'SYS-EX-5101',
            self::FX_REALIZED_VARIANCE => 'SYS-EQ-3003',
            self::REALIZED_CAPITAL_GAIN => 'SYS-IN-4101',
            self::REALIZED_CAPITAL_LOSS => 'SYS-EX-5102',
            self::LOAN_INTEREST_EXPENSE => 'SYS-EX-5103',
            self::LATE_FEE_PENALTY_EXPENSE => 'SYS-EX-5104',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::OPENING_BALANCE_EQUITY => 'Opening Balance Equity',
            self::RECONCILIATION_ADJUSTMENT_EQUITY => 'Reconciliation Adjustment Equity',
            self::SHARED_EXPENSE_RECEIVABLE => 'Shared Expense Receivable',
            self::MONEY_LENT_RECEIVABLE => 'Money Lent Receivable',
            self::TRANSFER_FEE_EXPENSE => 'Transfer Fee Expense',
            self::FX_REALIZED_VARIANCE => 'FX Realized Variance',
            self::REALIZED_CAPITAL_GAIN => 'Realized Capital Gain',
            self::REALIZED_CAPITAL_LOSS => 'Realized Capital Loss',
            self::LOAN_INTEREST_EXPENSE => 'Loan Interest Expense',
            self::LATE_FEE_PENALTY_EXPENSE => 'Late Fee & Penalty Expense',
        };
    }

    public function accountType(): LedgerAccountType
    {
        return match ($this) {
            self::OPENING_BALANCE_EQUITY,
            self::RECONCILIATION_ADJUSTMENT_EQUITY,
            self::FX_REALIZED_VARIANCE => LedgerAccountType::EQUITY,
            self::SHARED_EXPENSE_RECEIVABLE,
            self::MONEY_LENT_RECEIVABLE => LedgerAccountType::ASSET,
            self::REALIZED_CAPITAL_GAIN => LedgerAccountType::INCOME,
            self::TRANSFER_FEE_EXPENSE,
            self::REALIZED_CAPITAL_LOSS,
            self::LOAN_INTEREST_EXPENSE,
            self::LATE_FEE_PENALTY_EXPENSE => LedgerAccountType::EXPENSE,
        };
    }
}
