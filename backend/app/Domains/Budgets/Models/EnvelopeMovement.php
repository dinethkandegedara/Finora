<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Models;

use App\Domains\Budgets\Enums\EnvelopeMovementType;
use App\Domains\Identity\Models\User;
use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $budget_envelope_id
 * @property int|null $counter_envelope_id
 * @property int|null $budget_period_id
 * @property EnvelopeMovementType $movement_type
 * @property string $amount
 * @property Carbon $movement_date
 * @property string|null $memo
 * @property Carbon $created_at
 */
class EnvelopeMovement extends Model
{
    use BelongsToUser;

    public const UPDATED_AT = null;

    protected $table = 'envelope_movements';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'budget_envelope_id',
        'counter_envelope_id',
        'budget_period_id',
        'movement_type',
        'amount',
        'movement_date',
        'memo',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'movement_type' => EnvelopeMovementType::class,
            'movement_date' => 'date',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<BudgetEnvelope, $this> */
    public function envelope(): BelongsTo
    {
        return $this->belongsTo(BudgetEnvelope::class, 'budget_envelope_id');
    }

    /** @return BelongsTo<BudgetEnvelope, $this> */
    public function counterEnvelope(): BelongsTo
    {
        return $this->belongsTo(BudgetEnvelope::class, 'counter_envelope_id');
    }
}
