<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Enums;

enum TransactionType: string
{
    case INCOME = 'income';
    case EXPENSE = 'expense';
    case TRANSFER = 'transfer';
    case REFUND = 'refund';
    case ADJUSTMENT = 'adjustment';
    case DEBT_RECEIPT = 'debt_receipt';
    case DEBT_REPAYMENT = 'debt_repayment';
    case ASSET_PURCHASE = 'asset_purchase';
    case ASSET_DISPOSAL = 'asset_disposal';
    case INVESTMENT_BUY = 'investment_buy';
    case INVESTMENT_SELL = 'investment_sell';
    case INVESTMENT_INCOME = 'investment_income';

    /**
     * Whether funds flow into the primary financial account for this type.
     * Adjustments are direction-neutral at the type level (determined by journal lines).
     */
    public function isInflow(): ?bool
    {
        return match ($this) {
            self::INCOME,
            self::REFUND,
            self::DEBT_RECEIPT,
            self::ASSET_DISPOSAL,
            self::INVESTMENT_SELL,
            self::INVESTMENT_INCOME => true,
            self::EXPENSE,
            self::DEBT_REPAYMENT,
            self::ASSET_PURCHASE,
            self::INVESTMENT_BUY => false,
            self::TRANSFER,
            self::ADJUSTMENT => null,
        };
    }
}
