<?php

declare(strict_types=1);

namespace App\Domains\Goals\Services;

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Budgets\Contracts\EarmarkedGoalsTotalContract;
use App\Domains\Goals\Enums\GoalStatus;
use App\Domains\Goals\Models\GoalFundingAccount;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Models\ExchangeRate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

final class GoalEarmarkService implements EarmarkedGoalsTotalContract
{
    public function getAccountEarmarkedTotal(User $user, FinancialAccount $account): string
    {
        $rows = GoalFundingAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('financial_account_id', $account->id)
            ->whereHas('goal', static function ($q): void {
                $q->whereIn('status', [
                    GoalStatus::Active->value,
                    GoalStatus::Paused->value,
                    GoalStatus::Completed->value,
                ]);
            })
            ->get();

        $sum = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        foreach ($rows as $row) {
            $sum = $sum->plus(BigDecimal::of($row->earmarked_amount));
        }

        return $sum->toScale(4, RoundingMode::HalfUp)->__toString();
    }

    public function getAccountAvailableForEarmark(User $user, FinancialAccount $account): string
    {
        $balance = BigDecimal::of($account->current_balance);
        $earmarked = BigDecimal::of($this->getAccountEarmarkedTotal($user, $account));
        $available = $balance->minus($earmarked)->toScale(4, RoundingMode::HalfUp);

        return $available->isNegative() ? '0.0000' : $available->__toString();
    }

    public function assertFundingAccountEligible(FinancialAccount $account, string $goalCurrency): void
    {
        if ($account->account_type === AccountType::CREDIT_CARD) {
            throw ValidationException::withMessages([
                'funding_account_ids' => ['Credit card accounts cannot be used as goal funding accounts.'],
            ]);
        }

        if (strtoupper($account->currency_code) !== strtoupper($goalCurrency)) {
            throw ValidationException::withMessages([
                'funding_account_ids' => [
                    "Account {$account->name} currency ({$account->currency_code}) must match goal currency ({$goalCurrency}).",
                ],
            ]);
        }
    }

    public function assertCanEarmark(User $user, FinancialAccount $account, string $amount): void
    {
        if ($account->account_type === AccountType::CREDIT_CARD) {
            throw ValidationException::withMessages([
                'financial_account_id' => ['Credit card accounts cannot be earmarked for goals.'],
            ]);
        }

        $available = BigDecimal::of($this->getAccountAvailableForEarmark($user, $account));
        $requested = BigDecimal::of($amount);

        if ($requested->isGreaterThan($available)) {
            throw ValidationException::withMessages([
                'amount' => [
                    'INSUFFICIENT_ACCOUNT_BALANCE_FOR_EARMARK: Requested amount exceeds un-earmarked balance ('.$available->__toString().').',
                ],
            ]);
        }
    }

    /**
     * Implements Module 07 EarmarkedGoalsTotalContract: sums earmarked goal balances
     * on budget-pool accounts in the user's base currency.
     */
    public function totalBase(User $user): string
    {
        $profile = $user->financialProfile;
        $baseCurrency = $profile !== null ? $profile->base_currency_code : 'USD';

        $rows = GoalFundingAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('earmarked_amount', '>', 0)
            ->whereHas('goal', static function ($q): void {
                $q->whereIn('status', [GoalStatus::Active->value, GoalStatus::Paused->value]);
            })
            ->whereHas('financialAccount', static function ($q): void {
                $q->where('include_in_budget_pool', true)->where('is_archived', false);
            })
            ->with('financialAccount')
            ->get();

        $total = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        foreach ($rows as $row) {
            $acc = $row->financialAccount;
            if ($acc === null) {
                continue;
            }
            $amt = BigDecimal::of($row->earmarked_amount);
            if (strtoupper($acc->currency_code) !== strtoupper($baseCurrency)) {
                $rateRec = ExchangeRate::query()
                    ->where('base_currency_code', strtoupper($acc->currency_code))
                    ->where('quote_currency_code', strtoupper($baseCurrency))
                    ->orderByDesc('effective_date')
                    ->first();
                $rate = $rateRec !== null ? BigDecimal::of($rateRec->rate) : BigDecimal::one();
                $amt = $amt->multipliedBy($rate);
            }
            $total = $total->plus($amt);
        }

        return $total->toScale(4, RoundingMode::HalfUp)->__toString();
    }
}
