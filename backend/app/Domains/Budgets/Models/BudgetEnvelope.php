<?php

declare(strict_types=1);

namespace App\Domains\Budgets\Models;

use App\Domains\Categories\Models\Category;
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
 * @property int|null $category_id
 * @property string $name
 * @property string $current_balance
 * @property string|null $target_balance
 * @property string|null $color_token
 * @property string|null $icon_key
 * @property bool $is_archived
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Budget $budget
 * @property-read Category|null $category
 * @property-read Collection<int, EnvelopeMovement> $movements
 */
class BudgetEnvelope extends Model
{
    use BelongsToUser;

    protected $table = 'budget_envelopes';

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'budget_id',
        'category_id',
        'name',
        'current_balance',
        'target_balance',
        'color_token',
        'icon_key',
        'is_archived',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_archived' => 'boolean',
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

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /** @return HasMany<EnvelopeMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(EnvelopeMovement::class, 'budget_envelope_id');
    }
}
