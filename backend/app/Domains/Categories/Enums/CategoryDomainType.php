<?php

declare(strict_types=1);

namespace App\Domains\Categories\Enums;

use App\Domains\Ledger\Enums\LedgerAccountType;

enum CategoryDomainType: string
{
    case INCOME = 'income';
    case EXPENSE = 'expense';
    case ASSET = 'asset';
    case LIABILITY = 'liability';

    public function ledgerAccountType(): LedgerAccountType
    {
        return match ($this) {
            self::INCOME => LedgerAccountType::INCOME,
            self::EXPENSE => LedgerAccountType::EXPENSE,
            self::ASSET => LedgerAccountType::ASSET,
            self::LIABILITY => LedgerAccountType::LIABILITY,
        };
    }

    public function codePrefix(): string
    {
        return match ($this) {
            self::INCOME => 'CAT-IN-',
            self::EXPENSE => 'CAT-EX-',
            self::ASSET => 'CAT-AS-',
            self::LIABILITY => 'CAT-LI-',
        };
    }
}
