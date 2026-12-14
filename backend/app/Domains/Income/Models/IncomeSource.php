<?php

declare(strict_types=1);

namespace App\Domains\Income\Models;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use App\Domains\Income\Enums\IncomeStabilityType;
use App\Domains\Income\Enums\IncomeType;
use App\Domains\Income\Enums\PayCadence;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property IncomeType $income_type
 * @property IncomeStabilityType $stability_type
 * @property PayCadence $pay_cadence
 * @property string|null $payer_name
 * @property string $default_currency_code
 * @property int|null $default_financial_account_id
 * @property int|null $default_category_id
 * @property string|null $expected_gross_amount
 * @property string|null $expected_net_amount
 * @property int|null $expected_pay_day
 * @property array<int, array<string, mixed>>|null $default_deductions_json
 * @property bool $is_active
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class IncomeSource extends Model
{
    use BelongsToUser;

    protected $table = 'income_sources';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'name',
        'income_type',
        'stability_type',
        'pay_cadence',
        'payer_name',
        'default_currency_code',
        'default_financial_account_id',
        'default_category_id',
        'expected_gross_amount',
        'expected_net_amount',
        'expected_pay_day',
        'default_deductions_json',
        'is_active',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'income_type' => IncomeType::class,
            'stability_type' => IncomeStabilityType::class,
            'pay_cadence' => PayCadence::class,
            'expected_pay_day' => 'integer',
            'default_deductions_json' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<FinancialAccount, $this>
     */
    public function defaultFinancialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'default_financial_account_id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function defaultCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'default_category_id');
    }

    /**
     * @return HasMany<IncomeRecord, $this>
     */
    public function records(): HasMany
    {
        return $this->hasMany(IncomeRecord::class, 'income_source_id');
    }
}
