<?php

declare(strict_types=1);

namespace App\Domains\Goals\Models;

use App\Domains\Goals\Enums\GoalStatus;
use App\Domains\Goals\Enums\GoalType;
use App\Domains\Liabilities\Models\Liability;
use App\Shared\Traits\BelongsToUser;
use Database\Factories\FinancialGoalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property GoalType $goal_type
 * @property string $currency_code
 * @property string $target_amount
 * @property string $current_amount
 * @property string|null $target_date
 * @property int $priority
 * @property string|null $planned_monthly_contribution
 * @property int|null $linked_liability_id
 * @property int|null $emergency_months_target
 * @property string $icon_key
 * @property string $color_token
 * @property GoalStatus $status
 * @property Carbon|null $completed_at
 * @property string|null $notes
 */
final class FinancialGoal extends Model
{
    use BelongsToUser;

    /** @use HasFactory<FinancialGoalFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'goal_type',
        'currency_code',
        'target_amount',
        'current_amount',
        'target_date',
        'priority',
        'planned_monthly_contribution',
        'linked_liability_id',
        'emergency_months_target',
        'icon_key',
        'color_token',
        'status',
        'completed_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'goal_type' => GoalType::class,
            'status' => GoalStatus::class,
            'priority' => 'integer',
            'emergency_months_target' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    protected static function newFactory(): FinancialGoalFactory
    {
        return FinancialGoalFactory::new();
    }

    /**
     * @return BelongsTo<Liability, $this>
     */
    public function linkedLiability(): BelongsTo
    {
        return $this->belongsTo(Liability::class, 'linked_liability_id');
    }

    /**
     * @return HasMany<GoalFundingAccount, $this>
     */
    public function fundingAccounts(): HasMany
    {
        return $this->hasMany(GoalFundingAccount::class, 'financial_goal_id');
    }

    /**
     * @return HasMany<GoalContribution, $this>
     */
    public function contributions(): HasMany
    {
        return $this->hasMany(GoalContribution::class, 'financial_goal_id')
            ->orderByDesc('contribution_date')
            ->orderByDesc('id');
    }

    /**
     * @return HasMany<GoalMilestone, $this>
     */
    public function milestones(): HasMany
    {
        return $this->hasMany(GoalMilestone::class, 'financial_goal_id')
            ->orderBy('target_amount');
    }
}
