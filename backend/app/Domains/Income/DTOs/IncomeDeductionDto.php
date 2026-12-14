<?php

declare(strict_types=1);

namespace App\Domains\Income\DTOs;

use App\Domains\Income\Enums\DeductionType;

final readonly class IncomeDeductionDto
{
    public function __construct(
        public DeductionType $deductionType,
        public string $label,
        public string $amount,
        public ?int $expenseCategoryId = null,
        public ?int $destinationAccountId = null,
    ) {}
}
