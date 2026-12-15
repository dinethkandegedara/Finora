<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Enums\LedgerAccountType;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Domains\Liabilities\Enums\CompoundingFrequency;
use App\Domains\Liabilities\Enums\DayCountBasis;
use App\Domains\Liabilities\Enums\InterestConvention;
use App\Domains\Liabilities\Enums\LiabilityStatus;
use App\Domains\Liabilities\Enums\LiabilityType;
use App\Domains\Liabilities\Enums\PaymentFrequency;
use App\Domains\Liabilities\Enums\PrepaymentMode;
use App\Domains\Liabilities\Enums\RatePeriod;
use App\Domains\Liabilities\Models\Liability;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Liability>
 */
class LiabilityFactory extends Factory
{
    protected $model = Liability::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'ledger_account_id' => function (array $attrs): int {
                return LedgerAccount::query()->withoutTenantScope()->create([
                    'user_id' => $attrs['user_id'],
                    'code' => 'LI-'.strtoupper(Str::random(8)),
                    'name' => 'Factory Liability',
                    'account_type' => LedgerAccountType::LIABILITY,
                    'normal_balance' => NormalBalance::CREDIT,
                    'currency_code' => 'USD',
                    'system_key' => null,
                    'is_system' => false,
                    'is_active' => true,
                ])->id;
            },
            'name' => 'Personal Loan',
            'liability_type' => LiabilityType::PERSONAL_LOAN,
            'lender_name' => 'Test Bank',
            'currency_code' => 'USD',
            'principal_original' => '10000.0000',
            'principal_outstanding' => '10000.0000',
            'accrued_interest_unpaid' => '0.0000',
            'unpaid_fees' => '0.0000',
            'interest_convention' => InterestConvention::REDUCING_BALANCE,
            'day_count_basis' => DayCountBasis::ACT_365,
            'compounding_frequency' => CompoundingFrequency::MONTHLY,
            'day_count_basis' => DayCountBasis::ACT_365,
            'compounding_frequency' => CompoundingFrequency::MONTHLY,
            'interest_rate' => '12.000000',
            'rate_period' => RatePeriod::ANNUAL,
            'payment_frequency' => PaymentFrequency::MONTHLY,
            'prepayment_mode' => PrepaymentMode::REDUCE_TERM,
            'status' => LiabilityStatus::ACTIVE,
            'rate_period' => RatePeriod::ANNUAL,
            'payment_frequency' => PaymentFrequency::MONTHLY,
            'prepayment_mode' => PrepaymentMode::REDUCE_TERM,
            'status' => LiabilityStatus::ACTIVE,
            'term_periods' => 12,
            'start_date' => '2026-01-01',
            'last_accrual_date' => '2026-01-01',
        ];
    }
}
