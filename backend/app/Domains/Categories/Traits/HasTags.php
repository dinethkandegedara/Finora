<?php

declare(strict_types=1);

namespace App\Domains\Categories\Traits;

use App\Domains\Categories\Models\Tag;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

trait HasTags
{
    /**
     * @return MorphToMany<Tag, $this>
     */
    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable', 'taggables', 'taggable_id', 'tag_id')
            ->withPivot('user_id', 'created_at');
    }

    /**
     * @param  list<int>  $tagIds
     */
    public function syncUserTags(User $user, array $tagIds): void
    {
        $uniqueIds = array_values(array_unique(array_map(intval(...), $tagIds)));

        if ($uniqueIds !== []) {
            $ownedCount = Tag::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->whereIn('id', $uniqueIds)
                ->count();

            if ($ownedCount !== count($uniqueIds)) {
                throw new FinoraDomainException(
                    ErrorCode::CROSS_TENANT_FORBIDDEN,
                    'One or more selected tags do not belong to the authenticated user.',
                    422,
                    ['tag_ids' => ['Invalid tag selection.']],
                );
            }
        }

        $pivotData = [];
        $now = now();
        foreach ($uniqueIds as $id) {
            $pivotData[$id] = [
                'user_id' => $user->id,
                'created_at' => $now,
            ];
        }

        $this->tags()->sync($pivotData);
    }
}
