<?php

declare(strict_types=1);

namespace App\Domains\Goals\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $financial_goal_id
 * @property string $title
 * @property string $target_amount
 * @property string|null $target_percent
 * @property bool $is_reached
 * @property Carbon|null $reached_at
 * @property bool $is_system_default
 */
final class GoalMilestone extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'user_id',
        'financial_goal_id',
        'title',
        'target_amount',
        'target_percent',
        'is_reached',
        'reached_at',
        'is_system_default',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_reached' => 'boolean',
            'reached_at' => 'datetime',
            'is_system_default' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<FinancialGoal, $this>
     */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(FinancialGoal::class, 'financial_goal_id');
    }
}
