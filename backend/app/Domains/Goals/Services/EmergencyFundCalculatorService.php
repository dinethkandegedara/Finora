<?php

declare(strict_types=1);

namespace App\Domains\Goals\Services;

use App\Domains\Goals\Enums\GoalStatus;
use App\Domains\Goals\Enums\GoalType;
use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class EmergencyFundCalculatorService
{
    /**
     * @return array<string, mixed>
     */
    public function calculateReadiness(User $user, int $lookbackMonths = 6): array
    {
        $months = max(1, min(24, $lookbackMonths));
        $profile = $user->financialProfile;
        $baseCurrency = $profile !== null ? $profile->base_currency_code : 'USD';
        $cutoff = CarbonImmutable::today()->subMonths($months)->format('Y-m-d');

        // 1. Sum essential expenses from expense_details joined with posted transactions
        $essentialSum = DB::table('expense_details')
            ->join('transactions', 'transactions.id', '=', 'expense_details.transaction_id')
            ->where('expense_details.user_id', $user->id)
            ->where('expense_details.is_essential', true)
            ->where('transactions.status', TransactionStatus::POSTED->value)
            ->where('transactions.transaction_date', '>=', $cutoff)
            ->sum('expense_details.personal_share_amount');

        $totalBurn = BigDecimal::of((string) $essentialSum)->toScale(4, RoundingMode::HalfUp);

        // Fallback to all posted expense transactions if essential flags not yet populated
        if ($totalBurn->isZero()) {
            $allExpenseSum = DB::table('transactions')
                ->where('user_id', $user->id)
                ->where('transaction_type', TransactionType::EXPENSE->value)
                ->where('status', TransactionStatus::POSTED->value)
                ->where('transaction_date', '>=', $cutoff)
                ->sum('amount');
            $totalBurn = BigDecimal::of((string) $allExpenseSum)->toScale(4, RoundingMode::HalfUp);
        }

        // 2. Sum active/completed emergency_fund goal balances
        $efGoals = FinancialGoal::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('goal_type', GoalType::EmergencyFund->value)
            ->whereIn('status', [GoalStatus::Active->value, GoalStatus::Completed->value])
            ->get();

        $efBalance = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        foreach ($efGoals as $g) {
            $efBalance = $efBalance->plus(BigDecimal::of($g->current_amount));
        }

        if ($totalBurn->isZero()) {
            return [
                'base_currency_code' => $baseCurrency,
                'lookback_months' => $months,
                'requires_manual_baseline' => true,
                'average_monthly_essential_expenses_base' => '0.0000',
                'emergency_fund_balance_base' => $efBalance->toScale(4, RoundingMode::HalfUp)->__toString(),
                'months_covered' => null,
                'readiness_tier' => 'critical',
                'target_3_months_base' => '0.0000',
                'target_6_months_base' => '0.0000',
                'target_12_months_base' => '0.0000',
                'gap_to_6_months_base' => '0.0000',
            ];
        }

        $avgMonthly = $totalBurn->dividedBy($months, 4, RoundingMode::HalfUp);
        $target3 = $avgMonthly->multipliedBy(3)->toScale(4, RoundingMode::HalfUp);
        $target6 = $avgMonthly->multipliedBy(6)->toScale(4, RoundingMode::HalfUp);
        $target12 = $avgMonthly->multipliedBy(12)->toScale(4, RoundingMode::HalfUp);

        $monthsCovered = $efBalance->dividedBy($avgMonthly, 2, RoundingMode::HalfUp);
        $monthsFloat = $monthsCovered->toFloat();

        $tier = match (true) {
            $monthsFloat >= 6.0 => 'strong',
            $monthsFloat >= 3.0 => 'solid',
            $monthsFloat >= 1.0 => 'building',
            default => 'critical',
        };

        $gap6 = $target6->minus($efBalance)->toScale(4, RoundingMode::HalfUp);
        if ($gap6->isNegative()) {
            $gap6 = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        }

        return [
            'base_currency_code' => $baseCurrency,
            'lookback_months' => $months,
            'requires_manual_baseline' => false,
            'average_monthly_essential_expenses_base' => $avgMonthly->__toString(),
            'emergency_fund_balance_base' => $efBalance->toScale(4, RoundingMode::HalfUp)->__toString(),
            'months_covered' => $monthsCovered->__toString(),
            'readiness_tier' => $tier,
            'target_3_months_base' => $target3->__toString(),
            'target_6_months_base' => $target6->__toString(),
            'target_12_months_base' => $target12->__toString(),
            'gap_to_6_months_base' => $gap6->__toString(),
        ];
    }
}
