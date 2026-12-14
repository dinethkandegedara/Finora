<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BudgetThresholdCrossed
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly int $userId,
        public readonly int $budgetPeriodId,
        public readonly int $budgetAllocationId,
        public readonly string $categoryName,
        public readonly string $alertLevel,
        public readonly string $utilizationPercent,
        public readonly string $actualSpent,
        public readonly string $effectiveBudget,
    ) {}
}
