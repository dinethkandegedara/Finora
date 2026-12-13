<?php

declare(strict_types=1);

namespace App\Domains\Identity\Models;

use App\Shared\Traits\BelongsToUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $session_identifier
 * @property string $session_type
 * @property string $device_label
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $last_active_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class UserSession extends Model
{
    use BelongsToUser;

    protected $table = 'user_sessions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'session_identifier',
        'session_type',
        'device_label',
        'ip_address',
        'user_agent',
        'last_active_at',
        'revoked_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_active_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }
}
