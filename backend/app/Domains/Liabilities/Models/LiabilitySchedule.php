<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Models;

use App\Domains\Liabilities\Enums\ScheduleStatus;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $liability_id
 * @property int $installment_number
 * @property Carbon $due_date
 * @property string $opening_principal
 * @property string $scheduled_principal
 * @property string $scheduled_interest
 * @property string $scheduled_fees
 * @property string $scheduled_total
 * @property string $closing_principal
 * @property string $paid_amount
 * @property ScheduleStatus $status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class LiabilitySchedule extends Model
{
    use BelongsToUser;

    protected $table = 'liability_schedules';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'liability_id',
        'installment_number',
        'due_date',
        'opening_principal',
        'scheduled_principal',
        'scheduled_interest',
        'scheduled_fees',
        'scheduled_total',
        'closing_principal',
        'paid_amount',
        'status',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'installment_number' => 'integer',
            'due_date' => 'date',
            'status' => ScheduleStatus::class,
        ];
    }

    /** @return BelongsTo<Liability, $this> */
    public function liability(): BelongsTo
    {
        return $this->belongsTo(Liability::class, 'liability_id');
    }
}
