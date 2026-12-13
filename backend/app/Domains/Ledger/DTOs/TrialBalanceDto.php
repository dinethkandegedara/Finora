<?php

declare(strict_types=1);

namespace App\Domains\Ledger\DTOs;

final readonly class TrialBalanceDto
{
    /**
     * @param  list<LedgerBalanceDto>  $accounts
     */
    public function __construct(
        public ?string $asOfDate,
        public string $totalDebitsBase,
        public string $totalCreditsBase,
        public string $differenceBase,
        public bool $isBalanced,
        public array $accounts,
    ) {}
}
