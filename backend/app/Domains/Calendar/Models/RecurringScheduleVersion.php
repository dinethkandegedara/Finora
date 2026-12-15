<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Models;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Calendar\Enums\RecurrenceFrequency;
use App\Domains\Calendar\Enums\WeekendShiftRule;
use App\Domains\Categories\Models\Category;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $recurring_schedule_id
 * @property int $version_number
 * @property string $effective_from_date
 * @property string|null $effective_to_date
 * @property string $expected_amount
 * @property string $currency_code
 * @property int|null $financial_account_id
 * @property int|null $category_id
 * @property RecurrenceFrequency $recurrence_frequency
 * @property int $interval_count
 * @property int|null $day_of_month
 * @property int|null $day_of_week
 * @property int|null $end_after_occurrences
 * @property string|null $end_date
 * @property WeekendShiftRule $weekend_shift_rule
 */
final class RecurringScheduleVersion extends Model
{
    use BelongsToUser;

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'recurring_schedule_id',
        'version_number',
        'effective_from_date',
        'effective_to_date',
        'expected_amount',
        'currency_code',
        'financial_account_id',
        'category_id',
        'recurrence_frequency',
        'interval_count',
        'day_of_month',
        'day_of_week',
        'end_after_occurrences',
        'end_date',
        'weekend_shift_rule',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'recurrence_frequency' => RecurrenceFrequency::class,
            'interval_count' => 'integer',
            'day_of_month' => 'integer',
            'day_of_week' => 'integer',
            'end_after_occurrences' => 'integer',
            'weekend_shift_rule' => WeekendShiftRule::class,
        ];
    }

    /**
     * @return BelongsTo<RecurringSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(RecurringSchedule::class, 'recurring_schedule_id');
    }

    /**
     * @return BelongsTo<FinancialAccount, $this>
     */
    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }
}
