<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Models;

use App\Domains\Budgets\Enums\AllocationGroup;
use App\Domains\Budgets\Enums\RolloverMode;
use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $budget_period_id
 * @property int|null $category_id
 * @property AllocationGroup $allocation_group
 * @property string|null $label
 * @property string $planned_amount
 * @property string $rollover_in_amount
 * @property RolloverMode|null $rollover_mode_override
 * @property int $alert_threshold_percent
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read BudgetPeriod $period
 * @property-read Category|null $category
 */
class BudgetAllocation extends Model
{
    use BelongsToUser;

    protected $table = 'budget_allocations';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'budget_period_id',
        'category_id',
        'allocation_group',
        'label',
        'planned_amount',
        'rollover_in_amount',
        'rollover_mode_override',
        'alert_threshold_percent',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'allocation_group' => AllocationGroup::class,
            'rollover_mode_override' => RolloverMode::class,
            'alert_threshold_percent' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<BudgetPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(BudgetPeriod::class, 'budget_period_id');
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }
}
