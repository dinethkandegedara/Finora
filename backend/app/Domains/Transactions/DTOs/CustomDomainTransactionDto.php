<?php

declare(strict_types=1);

namespace App\Domains\Transactions\DTOs;

use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Transactions\Enums\TransactionType;

final readonly class CustomDomainTransactionDto
{
    /**
     * @param  list<int>  $tagIds
     */
    public function __construct(
        public TransactionType $transactionType,
        public int $financialAccountId,
        public string $transactionDate,
        public string $amount,
        public string $description,
        public JournalPostingDraft $journalDraft,
        public string $sourceModule,
        public int $sourceRecordId,
        public ?int $categoryId = null,
        public ?string $payee = null,
        public ?string $notes = null,
        public ?string $referenceNumber = null,
        public array $tagIds = [],
    ) {}
}
