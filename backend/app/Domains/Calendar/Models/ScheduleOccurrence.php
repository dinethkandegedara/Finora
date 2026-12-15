<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Models;

use App\Domains\Calendar\Enums\OccurrenceStatus;
use App\Domains\Transactions\Models\Transaction;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $recurring_schedule_id
 * @property int $recurring_schedule_version_id
 * @property int $occurrence_number
 * @property string $due_date
 * @property string $expected_amount
 * @property string $currency_code
 * @property string|null $actual_amount
 * @property string|null $actual_date
 * @property int|null $linked_transaction_id
 * @property OccurrenceStatus $status
 * @property bool $is_manual_override
 * @property string|null $notes
 */
final class ScheduleOccurrence extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'recurring_schedule_id',
        'recurring_schedule_version_id',
        'occurrence_number',
        'due_date',
        'expected_amount',
        'currency_code',
        'actual_amount',
        'actual_date',
        'linked_transaction_id',
        'status',
        'is_manual_override',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurrence_number' => 'integer',
            'status' => OccurrenceStatus::class,
            'is_manual_override' => 'boolean',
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
     * @return BelongsTo<RecurringScheduleVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(RecurringScheduleVersion::class, 'recurring_schedule_version_id');
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function linkedTransaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'linked_transaction_id');
    }
}
