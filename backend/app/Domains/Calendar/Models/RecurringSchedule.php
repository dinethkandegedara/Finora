<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Models;

use App\Domains\Calendar\Enums\AutoPostMode;
use App\Domains\Calendar\Enums\ScheduleDirection;
use App\Domains\Calendar\Enums\ScheduleStatus;
use App\Domains\Calendar\Enums\ScheduleType;
use App\Shared\Traits\BelongsToUser;
use Database\Factories\RecurringScheduleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property ScheduleType $schedule_type
 * @property ScheduleDirection $direction
 * @property string|null $source_entity_type
 * @property int|null $source_entity_id
 * @property AutoPostMode $auto_post_mode
 * @property int $reminder_days_before
 * @property ScheduleStatus $status
 * @property string|null $notes
 */
final class RecurringSchedule extends Model
{
    use BelongsToUser;

    /** @use HasFactory<RecurringScheduleFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'title',
        'schedule_type',
        'direction',
        'source_entity_type',
        'source_entity_id',
        'auto_post_mode',
        'reminder_days_before',
        'status',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'schedule_type' => ScheduleType::class,
            'direction' => ScheduleDirection::class,
            'auto_post_mode' => AutoPostMode::class,
            'status' => ScheduleStatus::class,
            'reminder_days_before' => 'integer',
        ];
    }

    protected static function newFactory(): RecurringScheduleFactory
    {
        return RecurringScheduleFactory::new();
    }

    /**
     * @return HasMany<RecurringScheduleVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(RecurringScheduleVersion::class, 'recurring_schedule_id')
            ->orderByDesc('version_number');
    }

    /**
     * @return HasOne<RecurringScheduleVersion, $this>
     */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(RecurringScheduleVersion::class, 'recurring_schedule_id')
            ->ofMany('version_number', 'max');
    }

    /**
     * @return HasMany<ScheduleOccurrence, $this>
     */
    public function occurrences(): HasMany
    {
        return $this->hasMany(ScheduleOccurrence::class, 'recurring_schedule_id')
            ->orderBy('due_date');
    }
}
