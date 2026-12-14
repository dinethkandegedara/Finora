<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Models;

use App\Domains\Budgets\Enums\BudgetPeriodStatus;
use App\Domains\Identity\Models\User;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $budget_id
 * @property string $period_label
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property string $expected_income_amount
 * @property string $total_allocated_amount
 * @property BudgetPeriodStatus $status
 * @property Carbon|null $closed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Budget $budget
 * @property-read Collection<int, BudgetAllocation> $allocations
 */
class BudgetPeriod extends Model
{
    use BelongsToUser;

    protected $table = 'budget_periods';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'budget_id',
        'period_label',
        'start_date',
        'end_date',
        'expected_income_amount',
        'total_allocated_amount',
        'status',
        'closed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'status' => BudgetPeriodStatus::class,
            'closed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Budget, $this> */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class, 'budget_id');
    }

    /** @return HasMany<BudgetAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(BudgetAllocation::class, 'budget_period_id');
    }
}
