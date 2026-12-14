<?php

declare(strict_types=1);

namespace App\Domains\Income\DTOs;

final readonly class RecordIncomeDto
{
    /**
     * @param  list<IncomeDeductionDto>  $deductions
     * @param  list<int>  $tagIds
     */
    public function __construct(
        public int $incomeSourceId,
        public int $financialAccountId,
        public string $receivedDate,
        public string $grossAmount,
        public ?int $categoryId = null,
        public ?string $payPeriodStart = null,
        public ?string $payPeriodEnd = null,
        public ?string $fxRateOverride = null,
        public ?string $referenceNumber = null,
        public ?string $notes = null,
        public ?int $expectedIncomeId = null,
        public array $deductions = [],
        public array $tagIds = [],
    ) {}
}
