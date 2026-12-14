<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Models;

use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Domains\Liabilities\Enums\CompoundingFrequency;
use App\Domains\Liabilities\Enums\DayCountBasis;
use App\Domains\Liabilities\Enums\InterestConvention;
use App\Domains\Liabilities\Enums\LiabilityStatus;
use App\Domains\Liabilities\Enums\LiabilityType;
use App\Domains\Liabilities\Enums\PaymentFrequency;
use App\Domains\Liabilities\Enums\PrepaymentMode;
use App\Domains\Liabilities\Enums\RatePeriod;
use App\Shared\Traits\BelongsToUser;
use Database\Factories\LiabilityFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $ledger_account_id
 * @property string $name
 * @property LiabilityType $liability_type
 * @property string|null $lender_name
 * @property string|null $account_reference
 * @property string $currency_code
 * @property string $principal_original
 * @property string $principal_outstanding
 * @property string $accrued_interest_unpaid
 * @property string $unpaid_fees
 * @property InterestConvention $interest_convention
 * @property DayCountBasis $day_count_basis
 * @property CompoundingFrequency $compounding_frequency
 * @property string $interest_rate
 * @property RatePeriod $rate_period
 * @property PaymentFrequency $payment_frequency
 * @property int|null $term_periods
 * @property Carbon $start_date
 * @property Carbon|null $first_payment_date
 * @property Carbon|null $maturity_date
 * @property Carbon $last_accrual_date
 * @property PrepaymentMode $prepayment_mode
 * @property array<string, mixed>|null $payment_waterfall_json
 * @property array<string, mixed>|null $custom_rule_config
 * @property int|null $linked_asset_id
 * @property LiabilityStatus $status
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, LiabilitySchedule> $schedules
 * @property-read Collection<int, LiabilityPayment> $payments
 */
class Liability extends Model
{
    use BelongsToUser;

    /** @use HasFactory<LiabilityFactory> */
    use HasFactory;

    protected $table = 'liabilities';

    protected static function newFactory(): LiabilityFactory
    {
        return LiabilityFactory::new();
    }

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'ledger_account_id',
        'name',
        'liability_type',
        'lender_name',
        'account_reference',
        'currency_code',
        'principal_original',
        'principal_outstanding',
        'accrued_interest_unpaid',
        'unpaid_fees',
        'interest_convention',
        'day_count_basis',
        'compounding_frequency',
        'interest_rate',
        'rate_period',
        'payment_frequency',
        'term_periods',
        'start_date',
        'first_payment_date',
        'maturity_date',
        'last_accrual_date',
        'prepayment_mode',
        'payment_waterfall_json',
        'custom_rule_config',
        'linked_asset_id',
        'status',
        'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'liability_type' => LiabilityType::class,
            'interest_convention' => InterestConvention::class,
            'day_count_basis' => DayCountBasis::class,
            'compounding_frequency' => CompoundingFrequency::class,
            'rate_period' => RatePeriod::class,
            'payment_frequency' => PaymentFrequency::class,
            'prepayment_mode' => PrepaymentMode::class,
            'status' => LiabilityStatus::class,
            'term_periods' => 'integer',
            'start_date' => 'date',
            'first_payment_date' => 'date',
            'maturity_date' => 'date',
            'last_accrual_date' => 'date',
            'payment_waterfall_json' => 'array',
            'custom_rule_config' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<LedgerAccount, $this> */
    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    /** @return HasMany<LiabilitySchedule, $this> */
    public function schedules(): HasMany
    {
        return $this->hasMany(LiabilitySchedule::class, 'liability_id');
    }

    /** @return HasMany<LiabilityPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(LiabilityPayment::class, 'liability_id');
    }
}
