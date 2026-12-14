<?php

declare(strict_types=1);

namespace App\Domains\Transactions\DTOs;

final readonly class TransactionSplitDto
{
    /**
     * @param  list<int>  $tagIds
     */
    public function __construct(
        public int $categoryId,
        public string $amount,
        public ?string $memo = null,
        public array $tagIds = [],
    ) {}
}
