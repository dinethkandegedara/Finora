<?php

declare(strict_types=1);

namespace App\Domains\Ledger\DTOs;

final readonly class LedgerPeriodDto
{
    public function __construct(
        public int $ledgerAccountId,
        public string $fromDate,
        public string $toDate,
        public string $debitNativeTotal,
        public string $creditNativeTotal,
        public string $netNativeChange,
        public string $debitBaseTotal,
        public string $creditBaseTotal,
        public string $netBaseChange,
    ) {}
}
