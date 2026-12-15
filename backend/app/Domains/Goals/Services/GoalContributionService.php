<?php

declare(strict_types=1);

namespace App\Domains\Goals\Services;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Goals\Enums\GoalContributionType;
use App\Domains\Goals\Enums\GoalStatus;
use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Goals\Models\GoalContribution;
use App\Domains\Goals\Models\GoalFundingAccount;
use App\Domains\Goals\Models\GoalMilestone;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\DTOs\CreateTransactionDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\TransactionPostingService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GoalContributionService
{
    public function __construct(
        private readonly GoalEarmarkService $earmarkService,
        private readonly TransactionPostingService $postingService,
    ) {}

    /**
     * Contribute to a goal via virtual earmark OR atomic bank transfer + earmark.
     *
     * @param  array<string, mixed>  $data
     */
    public function contribute(User $user, FinancialGoal $goal, array $data): GoalContribution
    {
        return DB::transaction(function () use ($user, $goal, $data): GoalContribution {
            $mode = (string) ($data['contribution_type'] ?? 'earmark');
            $amount = BigDecimal::of((string) $data['amount'])->toScale(4, RoundingMode::HalfUp)->__toString();
            $date = (string) ($data['contribution_date'] ?? CarbonImmutable::today()->format('Y-m-d'));
            $notes = isset($data['notes']) ? (string) $data['notes'] : null;

            $linkedTxId = null;

            if ($mode === GoalContributionType::TransferContribution->value) {
                $sourceId = (int) $data['source_account_id'];
                $destId = (int) $data['destination_account_id'];

                /** @var FinancialAccount $destAccount */
                $destAccount = FinancialAccount::query()->where('user_id', $user->id)->findOrFail($destId);
                $this->earmarkService->assertFundingAccountEligible($destAccount, $goal->currency_code);

                $tx = $this->postingService->create($user, new CreateTransactionDto(
                    transactionType: TransactionType::TRANSFER,
                    financialAccountId: $sourceId,
                    transactionDate: $date,
                    amount: $amount,
                    description: 'Goal Contribution: '.$goal->name,
                    counterAccountId: $destId,
                    notes: $notes,
                ));
                $linkedTxId = $tx->id;
                $targetAccount = $destAccount->fresh() ?? $destAccount;
            } else {
                /** @var FinancialAccount $targetAccount */
                $targetAccount = FinancialAccount::query()
                    ->where('user_id', $user->id)
                    ->findOrFail((int) $data['financial_account_id']);

                $this->earmarkService->assertFundingAccountEligible($targetAccount, $goal->currency_code);
                $this->earmarkService->assertCanEarmark($user, $targetAccount, $amount);
            }

            /** @var GoalFundingAccount $funding */
            $funding = GoalFundingAccount::query()->firstOrCreate(
                [
                    'financial_goal_id' => $goal->id,
                    'financial_account_id' => $targetAccount->id,
                ],
                [
                    'user_id' => $user->id,
                    'earmarked_amount' => '0.0000',
                ],
            );

            $funding->earmarked_amount = BigDecimal::of($funding->earmarked_amount)
                ->plus(BigDecimal::of($amount))
                ->toScale(4, RoundingMode::HalfUp)
                ->__toString();
            $funding->save();

            $contribution = GoalContribution::query()->create([
                'user_id' => $user->id,
                'financial_goal_id' => $goal->id,
                'financial_account_id' => $targetAccount->id,
                'linked_transaction_id' => $linkedTxId,
                'contribution_type' => GoalContributionType::from($mode),
                'amount' => $amount,
                'contribution_date' => $date,
                'notes' => $notes,
            ]);

            $this->recalculateGoalTotalsAndMilestones($goal);

            return $contribution->fresh(['financialAccount', 'linkedTransaction']) ?? $contribution;
        });
    }

    /**
     * Withdraw/release earmarked funds from a goal back to available account liquidity.
     *
     * @param  array<string, mixed>  $data
     */
    public function withdraw(User $user, FinancialGoal $goal, array $data): GoalContribution
    {
        return DB::transaction(function () use ($user, $goal, $data): GoalContribution {
            $accountId = (int) $data['financial_account_id'];
            $amount = BigDecimal::of((string) $data['amount'])->toScale(4, RoundingMode::HalfUp);
            $date = (string) ($data['contribution_date'] ?? CarbonImmutable::today()->format('Y-m-d'));
            $notes = isset($data['notes']) ? (string) $data['notes'] : null;

            /** @var GoalFundingAccount|null $funding */
            $funding = GoalFundingAccount::query()
                ->where('financial_goal_id', $goal->id)
                ->where('financial_account_id', $accountId)
                ->first();

            $earmarked = $funding !== null ? BigDecimal::of($funding->earmarked_amount) : BigDecimal::zero();
            if ($funding === null || $amount->isGreaterThan($earmarked)) {
                throw ValidationException::withMessages([
                    'amount' => ['Cannot withdraw more than the earmarked amount on this funding account.'],
                ]);
            }

            $funding->earmarked_amount = $earmarked->minus($amount)->toScale(4, RoundingMode::HalfUp)->__toString();
            $funding->save();

            $release = GoalContribution::query()->create([
                'user_id' => $user->id,
                'financial_goal_id' => $goal->id,
                'financial_account_id' => $accountId,
                'linked_transaction_id' => null,
                'contribution_type' => GoalContributionType::Release,
                'amount' => $amount->__toString(),
                'contribution_date' => $date,
                'notes' => $notes,
            ]);

            $this->recalculateGoalTotalsAndMilestones($goal);

            return $release->fresh(['financialAccount']) ?? $release;
        });
    }

    public function recalculateGoalTotalsAndMilestones(FinancialGoal $goal): void
    {
        $rows = GoalFundingAccount::query()
            ->where('financial_goal_id', $goal->id)
            ->get();

        $sum = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        foreach ($rows as $row) {
            $sum = $sum->plus(BigDecimal::of($row->earmarked_amount));
        }

        $goal->current_amount = $sum->toScale(4, RoundingMode::HalfUp)->__toString();
        $target = BigDecimal::of($goal->target_amount);

        if ($sum->isGreaterThanOrEqualTo($target)) {
            $goal->status = GoalStatus::Completed;
            $goal->completed_at = $goal->completed_at ?? now();
        } elseif ($goal->status === GoalStatus::Completed) {
            $goal->status = GoalStatus::Active;
            $goal->completed_at = null;
        }
        $goal->save();

        // Sync milestones
        $milestones = GoalMilestone::query()->where('financial_goal_id', $goal->id)->get();
        foreach ($milestones as $m) {
            $reached = $sum->isGreaterThanOrEqualTo(BigDecimal::of($m->target_amount));
            if ($reached && ! $m->is_reached) {
                $m->is_reached = true;
                $m->reached_at = now();
                $m->save();
            } elseif (! $reached && $m->is_reached) {
                $m->is_reached = false;
                $m->reached_at = null;
                $m->save();
            }
        }
    }
}
