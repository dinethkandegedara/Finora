<?php

declare(strict_types=1);

namespace App\Domains\Goals\Events;

use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Goals\Models\GoalMilestone;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class GoalMilestoneReached
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly FinancialGoal $goal,
        public readonly GoalMilestone $milestone,
    ) {}
}
