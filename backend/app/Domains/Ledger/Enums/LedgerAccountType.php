<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Enums;

enum LedgerAccountType: string
{
    case ASSET = 'asset';
    case LIABILITY = 'liability';
    case EQUITY = 'equity';
    case INCOME = 'income';
    case EXPENSE = 'expense';

    public function normalBalance(): NormalBalance
    {
        return match ($this) {
            self::ASSET, self::EXPENSE => NormalBalance::DEBIT,
            self::LIABILITY, self::EQUITY, self::INCOME => NormalBalance::CREDIT,
        };
    }
}
