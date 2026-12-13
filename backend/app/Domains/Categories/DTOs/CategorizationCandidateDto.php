<?php

declare(strict_types=1);

namespace App\Domains\Categories\DTOs;

final readonly class CategorizationCandidateDto
{
    public function __construct(
        public string $description = '',
        public ?string $payee = null,
        public ?string $amount = null,
        public ?int $financialAccountId = null,
        public ?string $transactionType = null,
    ) {}
}
