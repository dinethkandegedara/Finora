<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Services;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Budgets\Contracts\EarmarkedGoalsTotalContract;
use App\Domains\Budgets\Models\BudgetEnvelope;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\ExchangeRateResolverService;
use App\Domains\Reference\Models\Currency;
use App\Shared\Money\MoneyMathService;
use App\Shared\Money\MoneyValue;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

class UnallocatedFundsService
{
    public function __construct(
        private readonly EarmarkedGoalsTotalContract $earmarkedGoals,
        private readonly ExchangeRateResolverService $fxResolver,
        private readonly MoneyMathService $moneyMath,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function calculate(User $user): array
    {
        $profile = $user->financialProfile;
        $baseCurrency = strtoupper($profile !== null ? $profile->base_currency_code : 'USD');
        $baseScale = (int) (Currency::query()->where('code', $baseCurrency)->value('decimal_digits') ?? 2);
        $today = Carbon::today()->toDateString();

        $accounts = FinancialAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('is_archived', false)
            ->where('include_in_budget_pool', true)
            ->get();

        $poolBase = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        foreach ($accounts as $acc) {
            $bal = $this->toBase($user->id, $acc->current_balance, $acc->currency_code, $baseCurrency, $baseScale, $today);
            $poolBase = $poolBase->plus($bal)->toScale(4, RoundingMode::HalfUp);
        }

        $envelopes = BudgetEnvelope::query()
            ->withoutTenantScope()
            ->with('budget')
            ->where('user_id', $user->id)
            ->where('is_archived', false)
            ->get();

        $envelopesBase = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        foreach ($envelopes as $env) {
            $envAmt = $this->toBase($user->id, $env->current_balance, $env->budget->currency_code, $baseCurrency, $baseScale, $today);
            $envelopesBase = $envelopesBase->plus($envAmt)->toScale(4, RoundingMode::HalfUp);
        }

        $goalsBase = BigDecimal::of($this->earmarkedGoals->totalBase($user))->toScale(4, RoundingMode::HalfUp);
        $unallocated = $poolBase->minus($envelopesBase)->minus($goalsBase)->toScale(4, RoundingMode::HalfUp);

        return [
            'base_currency_code' => $baseCurrency,
            'budgetable_liquid_pool_base' => $poolBase->__toString(),
            'total_envelopes_base' => $envelopesBase->__toString(),
            'total_earmarked_goals_base' => $goalsBase->__toString(),
            'unallocated_funds_base' => $unallocated->__toString(),
            'is_over_allocated' => $unallocated->isNegative(),
        ];
    }

    private function toBase(
        int $userId,
        string $amount,
        string $currency,
        string $baseCurrency,
        int $baseScale,
        string $date,
    ): BigDecimal {
        $dec = BigDecimal::of($amount)->toScale(4, RoundingMode::HalfUp);
        if ($currency === $baseCurrency || $dec->isZero()) {
            return $dec;
        }

        $nativeScale = (int) (Currency::query()->where('code', $currency)->value('decimal_digits') ?? 2);
        $fx = $this->fxResolver->resolve($userId, $currency, $baseCurrency, $date);
        $conv = $this->moneyMath->convert(new MoneyValue($dec->__toString(), $currency, $nativeScale), $baseCurrency, $baseScale, $fx->rate);

        return BigDecimal::of($conv->amount)->toScale(4, RoundingMode::HalfUp);
    }
}
