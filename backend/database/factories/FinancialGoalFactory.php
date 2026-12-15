<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Goals\Enums\GoalStatus;
use App\Domains\Goals\Enums\GoalType;
use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinancialGoal>
 */
final class FinancialGoalFactory extends Factory
{
    protected $model = FinancialGoal::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => 'Emergency Fund',
            'goal_type' => GoalType::EmergencyFund,
            'currency_code' => 'USD',
            'target_amount' => '10000.0000',
            'current_amount' => '0.0000',
            'target_date' => '2027-12-31',
            'priority' => 1,
            'planned_monthly_contribution' => '500.0000',
            'icon_key' => 'zmdi-shield-check',
            'color_token' => '#04b962',
            'status' => GoalStatus::Active,
        ];
    }
}
