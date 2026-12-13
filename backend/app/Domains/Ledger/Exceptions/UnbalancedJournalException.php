<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Exceptions;

use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;

class UnbalancedJournalException extends FinoraDomainException
{
    public function __construct(string $debitTotal, string $creditTotal, string $currencyCode)
    {
        parent::__construct(
            ErrorCode::LEDGER_UNBALANCED_ENTRY,
            sprintf(
                'Journal entry is unbalanced in %s: total debits (%s) !== total credits (%s).',
                $currencyCode,
                $debitTotal,
                $creditTotal,
            ),
            422,
            [
                'debit_total' => $debitTotal,
                'credit_total' => $creditTotal,
                'currency_code' => $currencyCode,
            ],
        );
    }
}
