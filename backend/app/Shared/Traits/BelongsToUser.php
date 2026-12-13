<?php

declare(strict_types=1);

namespace App\Shared\Traits;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Enforces mandatory row-level tenant isolation by authenticated user_id.
 */
trait BelongsToUser
{
    public const TENANT_SCOPE_NAME = 'finora_tenant';

    public static function bootBelongsToUser(): void
    {
        static::addGlobalScope(self::TENANT_SCOPE_NAME, static function (Builder $builder): void {
            $userId = Auth::id();
            if ($userId !== null) {
                $builder->where($builder->qualifyColumn('user_id'), $userId);
            }
        });

        static::creating(static function (Model $model): void {
            if ($model->getAttribute('user_id') === null && Auth::id() !== null) {
                $model->setAttribute('user_id', Auth::id());
            }
        });
    }

    /**
     * Explicit escape hatch strictly for CLI commands, queue workers, and system checks.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWithoutTenantScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope(self::TENANT_SCOPE_NAME);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
