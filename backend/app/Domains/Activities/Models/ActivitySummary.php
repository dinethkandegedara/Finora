<?php

declare(strict_types=1);

namespace App\Domains\Activities\Models;

use App\Domains\Transactions\Models\Transaction;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $income_activity_id
 * @property string $period_start_date
 * @property string $period_end_date
 * @property string $gross_revenue
 * @property string $operating_costs
 * @property string|null $distance_km
 * @property string|null $working_hours
 * @property int|null $trip_or_job_count
 * @property int|null $linked_transaction_id
 * @property string|null $notes
 */
final class ActivitySummary extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'income_activity_id',
        'period_start_date',
        'period_end_date',
        'gross_revenue',
        'operating_costs',
        'distance_km',
        'working_hours',
        'trip_or_job_count',
        'linked_transaction_id',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trip_or_job_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<IncomeActivity, $this>
     */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(IncomeActivity::class, 'income_activity_id');
    }

    /**
     * @return BelongsTo<Transaction, $this>
     */
    public function linkedTransaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'linked_transaction_id');
    }
}
