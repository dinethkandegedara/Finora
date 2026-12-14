<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Models;

use App\Domains\Budgets\Enums\BudgetCadence;
use App\Domains\Budgets\Enums\BudgetMethodology;
use App\Domains\Budgets\Enums\RolloverMode;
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
 * @property string $name
 * @property BudgetMethodology $methodology
 * @property BudgetCadence $cadence
 * @property int $cycle_start_day
 * @property string $currency_code
 * @property RolloverMode $default_rollover_mode
 * @property array<string, string>|null $percentage_rules_json
 * @property bool $is_active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, BudgetPeriod> $periods
 * @property-read Collection<int, BudgetEnvelope> $envelopes
 */
class Budget extends Model
{
    use BelongsToUser;

    protected $table = 'budgets';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'name',
        'methodology',
        'cadence',
        'cycle_start_day',
        'currency_code',
        'default_rollover_mode',
        'percentage_rules_json',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'methodology' => BudgetMethodology::class,
            'cadence' => BudgetCadence::class,
            'default_rollover_mode' => RolloverMode::class,
            'cycle_start_day' => 'integer',
            'percentage_rules_json' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<BudgetPeriod, $this> */
    public function periods(): HasMany
    {
        return $this->hasMany(BudgetPeriod::class, 'budget_id');
    }

    /** @return HasMany<BudgetEnvelope, $this> */
    public function envelopes(): HasMany
    {
        return $this->hasMany(BudgetEnvelope::class, 'budget_id');
    }
}
