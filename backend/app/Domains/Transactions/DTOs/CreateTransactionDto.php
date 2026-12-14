<?php

declare(strict_types=1);

namespace App\Domains\Transactions\DTOs;

use App\Domains\Transactions\Enums\TransactionType;

final readonly class CreateTransactionDto
{
    /**
     * @param  list<int>  $tagIds
     * @param  list<TransactionSplitDto>  $splits
     */
    public function __construct(
        public TransactionType $transactionType,
        public int $financialAccountId,
        public string $transactionDate,
        public string $amount,
        public string $description,
        public ?int $counterAccountId = null,
        public ?int $categoryId = null,
        public ?int $parentTransactionId = null,
        public ?string $payee = null,
        public ?string $notes = null,
        public ?string $referenceNumber = null,
        public ?string $fxRateOverride = null,
        public ?string $destinationAmount = null,
        public ?string $feeAmount = null,
        public ?string $adjustmentDirection = null,
        public bool $isSplit = false,
        public array $splits = [],
        public array $tagIds = [],
        public bool $autoCategorize = false,
        public ?int $importBatchId = null,
    ) {}
}
