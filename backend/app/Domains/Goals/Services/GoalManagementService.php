<?php

declare(strict_types=1);

namespace App\Domains\Goals\Services;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Goals\Enums\GoalStatus;
use App\Domains\Goals\Enums\GoalType;
use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Goals\Models\GoalFundingAccount;
use App\Domains\Goals\Models\GoalMilestone;
use App\Domains\Identity\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

final class GoalManagementService
{
    public function __construct(
        private readonly GoalEarmarkService $earmarkService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createGoal(User $user, array $data): FinancialGoal
    {
        return DB::transaction(function () use ($user, $data): FinancialGoal {
            $currency = strtoupper((string) ($data['currency_code'] ?? 'USD'));
            $targetAmount = BigDecimal::of((string) $data['target_amount'])
                ->toScale(4, RoundingMode::HalfUp)
                ->__toString();

            $goal = FinancialGoal::query()->create([
                'user_id' => $user->id,
                'name' => (string) $data['name'],
                'goal_type' => GoalType::from((string) $data['goal_type']),
                'currency_code' => $currency,
                'target_amount' => $targetAmount,
                'current_amount' => '0.0000',
                'target_date' => isset($data['target_date']) ? (string) $data['target_date'] : null,
                'priority' => (int) ($data['priority'] ?? 3),
                'planned_monthly_contribution' => isset($data['planned_monthly_contribution'])
                    ? BigDecimal::of((string) $data['planned_monthly_contribution'])->toScale(4, RoundingMode::HalfUp)->__toString()
                    : null,
                'linked_liability_id' => isset($data['linked_liability_id']) ? (int) $data['linked_liability_id'] : null,
                'emergency_months_target' => isset($data['emergency_months_target']) ? (int) $data['emergency_months_target'] : null,
                'icon_key' => (string) ($data['icon_key'] ?? 'zmdi-flag'),
                'color_token' => (string) ($data['color_token'] ?? '#04b962'),
                'status' => GoalStatus::Active,
                'notes' => isset($data['notes']) ? (string) $data['notes'] : null,
            ]);

            // Auto-create default 25%, 50%, 75%, 100% milestones
            foreach ([25, 50, 75, 100] as $pct) {
                $milestoneTarget = BigDecimal::of($targetAmount)
                    ->multipliedBy($pct)
                    ->dividedBy(100, 4, RoundingMode::HalfUp)
                    ->__toString();

                GoalMilestone::query()->create([
                    'user_id' => $user->id,
                    'financial_goal_id' => $goal->id,
                    'title' => "{$pct}% Milestone",
                    'target_amount' => $milestoneTarget,
                    'target_percent' => number_format($pct, 2, '.', ''),
                    'is_reached' => false,
                    'is_system_default' => true,
                ]);
            }

            // Link funding accounts if provided
            if (isset($data['funding_account_ids']) && is_array($data['funding_account_ids'])) {
                foreach ($data['funding_account_ids'] as $accountId) {
                    /** @var FinancialAccount $account */
                    $account = FinancialAccount::query()
                        ->where('user_id', $user->id)
                        ->findOrFail((int) $accountId);

                    $this->earmarkService->assertFundingAccountEligible($account, $currency);

                    GoalFundingAccount::query()->firstOrCreate(
                        [
                            'financial_goal_id' => $goal->id,
                            'financial_account_id' => $account->id,
                        ],
                        [
                            'user_id' => $user->id,
                            'earmarked_amount' => '0.0000',
                        ],
                    );
                }
            }

            return $goal->fresh(['fundingAccounts.financialAccount', 'milestones']) ?? $goal;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateGoal(User $user, FinancialGoal $goal, array $data): FinancialGoal
    {
        return DB::transaction(function () use ($user, $goal, $data): FinancialGoal {
            foreach (['name', 'target_date', 'icon_key', 'color_token', 'notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $goal->setAttribute($field, $data[$field]);
                }
            }
            if (isset($data['priority'])) {
                $goal->priority = (int) $data['priority'];
            }
            if (isset($data['status'])) {
                $goal->status = GoalStatus::from((string) $data['status']);
            }
            if (array_key_exists('planned_monthly_contribution', $data)) {
                $goal->planned_monthly_contribution = $data['planned_monthly_contribution'] !== null
                    ? BigDecimal::of((string) $data['planned_monthly_contribution'])->toScale(4, RoundingMode::HalfUp)->__toString()
                    : null;
            }
            $goal->save();

            if (isset($data['funding_account_ids']) && is_array($data['funding_account_ids'])) {
                foreach ($data['funding_account_ids'] as $accountId) {
                    /** @var FinancialAccount $account */
                    $account = FinancialAccount::query()
                        ->where('user_id', $user->id)
                        ->findOrFail((int) $accountId);

                    $this->earmarkService->assertFundingAccountEligible($account, $goal->currency_code);

                    GoalFundingAccount::query()->firstOrCreate(
                        [
                            'financial_goal_id' => $goal->id,
                            'financial_account_id' => $account->id,
                        ],
                        [
                            'user_id' => $user->id,
                            'earmarked_amount' => '0.0000',
                        ],
                    );
                }
            }

            return $goal->fresh(['fundingAccounts.financialAccount', 'milestones']) ?? $goal;
        });
    }

    /**
     * Cancel goal and release all earmarked funds back to available account liquidity.
     */
    public function cancelGoal(FinancialGoal $goal): FinancialGoal
    {
        return DB::transaction(function () use ($goal): FinancialGoal {
            GoalFundingAccount::query()
                ->where('financial_goal_id', $goal->id)
                ->update(['earmarked_amount' => '0.0000']);

            $goal->current_amount = '0.0000';
            $goal->status = GoalStatus::Cancelled;
            $goal->save();

            return $goal->fresh(['fundingAccounts']) ?? $goal;
        });
    }
}
