<?php

declare(strict_types=1);

namespace App\Domains\Accounts\DTOs;

final readonly class TransferDto
{
    public function __construct(
        public int $fromAccountId,
        public int $toAccountId,
        public string $sourceAmount,
        public string $entryDate,
        public ?string $destinationAmount = null,
        public ?string $fxRate = null,
        public ?string $feeAmount = null,
        public ?string $description = null,
        public ?string $memo = null,
    ) {}
}
