<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Strategies;

use App\Domains\Liabilities\Contracts\InterestCalculationStrategyContract;
use App\Domains\Liabilities\Enums\InterestConvention;

class InterestStrategyFactory
{
    public function make(InterestConvention $convention): InterestCalculationStrategyContract
    {
        return match ($convention) {
            InterestConvention::SIMPLE => new SimpleInterestStrategy,
            InterestConvention::COMPOUND => new CompoundInterestStrategy,
            InterestConvention::FIXED_FEE => new FixedFeeStrategy,
            InterestConvention::REDUCING_BALANCE => new ReducingBalanceStrategy,
            InterestConvention::FLAT_RATE => new FlatRateStrategy,
            InterestConvention::DAILY_ACCRUAL,
            InterestConvention::MONTHLY_ACCRUAL,
            InterestConvention::ANNUAL_ACCRUAL => new PeriodicAccrualStrategy,
            InterestConvention::CUSTOM_TIERED => new CustomTieredRuleStrategy,
        };
    }
}
