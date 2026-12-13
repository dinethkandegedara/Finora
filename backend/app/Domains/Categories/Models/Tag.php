<?php

declare(strict_types=1);

namespace App\Domains\Categories\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $slug
 * @property string $tag_kind
 * @property string $color_token
 * @property string|null $icon_key
 * @property bool $is_archived
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Tag extends Model
{
    use BelongsToUser;

    protected $table = 'tags';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'tag_kind',
        'color_token',
        'icon_key',
        'is_archived',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_archived' => 'boolean',
        ];
    }
}
