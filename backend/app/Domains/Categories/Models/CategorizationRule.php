<?php

declare(strict_types=1);

namespace App\Domains\Categories\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property int $priority
 * @property string $match_logic
 * @property list<array<string, mixed>> $conditions_json
 * @property int|null $assign_category_id
 * @property list<int>|null $assign_tag_ids
 * @property bool $stop_on_match
 * @property bool $is_active
 * @property int $hit_count
 * @property Carbon|null $last_matched_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Category|null $assignCategory
 */
class CategorizationRule extends Model
{
    use BelongsToUser;

    protected $table = 'categorization_rules';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'name',
        'priority',
        'match_logic',
        'conditions_json',
        'assign_category_id',
        'assign_tag_ids',
        'stop_on_match',
        'is_active',
        'hit_count',
        'last_matched_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'conditions_json' => 'array',
            'assign_tag_ids' => 'array',
            'stop_on_match' => 'boolean',
            'is_active' => 'boolean',
            'hit_count' => 'integer',
            'last_matched_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function assignCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'assign_category_id');
    }
}
