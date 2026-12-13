<?php

declare(strict_types=1);

namespace App\Domains\Accounts\Enums;

use App\Domains\Ledger\Enums\LedgerAccountType;

enum AccountType: string
{
    case CASH = 'cash';
    case BANK = 'bank';
    case SAVINGS = 'savings';
    case CURRENT = 'current';
    case FIXED_DEPOSIT = 'fixed_deposit';
    case DIGITAL_WALLET = 'digital_wallet';
    case CREDIT_CARD = 'credit_card';
    case INVESTMENT = 'investment';
    case FOREIGN_CURRENCY = 'foreign_currency';

    public function ledgerAccountType(): LedgerAccountType
    {
        return match ($this) {
            self::CREDIT_CARD => LedgerAccountType::LIABILITY,
            default => LedgerAccountType::ASSET,
        };
    }

    public function defaultIsLiquid(): bool
    {
        return match ($this) {
            self::FIXED_DEPOSIT => false,
            default => true,
        };
    }

    public function defaultIncludeInBudgetPool(): bool
    {
        return match ($this) {
            self::FIXED_DEPOSIT, self::INVESTMENT => false,
            default => true,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::CASH => 'Cash',
            self::BANK => 'Bank Account',
            self::SAVINGS => 'Savings Account',
            self::CURRENT => 'Current Account',
            self::FIXED_DEPOSIT => 'Fixed Deposit',
            self::DIGITAL_WALLET => 'Digital Wallet',
            self::CREDIT_CARD => 'Credit Card',
            self::INVESTMENT => 'Investment Account',
            self::FOREIGN_CURRENCY => 'Foreign Currency Account',
        };
    }
}
