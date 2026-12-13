<?php

declare(strict_types=1);

namespace App\Domains\Ledger\DTOs;

final readonly class LedgerBalanceDto
{
    public function __construct(
        public int $ledgerAccountId,
        public string $currencyCode,
        public string $debitNativeTotal,
        public string $creditNativeTotal,
        public string $nativeBalance,
        public string $debitBaseTotal,
        public string $creditBaseTotal,
        public string $baseBalance,
        public ?string $asOfDate,
    ) {}
}
