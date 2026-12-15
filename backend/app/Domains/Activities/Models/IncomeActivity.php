<?php

declare(strict_types=1);

namespace App\Domains\Activities\Models;

use App\Domains\Activities\Enums\ActivityStatus;
use App\Domains\Activities\Enums\ActivityType;
use App\Domains\Assets\Models\Asset;
use App\Shared\Traits\BelongsToUser;
use Database\Factories\IncomeActivityFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property ActivityType $activity_type
 * @property string $currency_code
 * @property int|null $linked_asset_id
 * @property ActivityStatus $status
 * @property string|null $notes
 */
final class IncomeActivity extends Model
{
    use BelongsToUser;

    /** @use HasFactory<IncomeActivityFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'activity_type',
        'currency_code',
        'linked_asset_id',
        'status',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activity_type' => ActivityType::class,
            'status' => ActivityStatus::class,
        ];
    }

    protected static function newFactory(): IncomeActivityFactory
    {
        return IncomeActivityFactory::new();
    }

    /**
     * @return BelongsTo<Asset, $this>
     */
    public function linkedAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'linked_asset_id');
    }

    /**
     * @return HasMany<ActivitySummary, $this>
     */
    public function summaries(): HasMany
    {
        return $this->hasMany(ActivitySummary::class, 'income_activity_id')
            ->orderByDesc('period_start_date');
    }
}
