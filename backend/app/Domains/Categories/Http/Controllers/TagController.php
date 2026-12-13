<?php

declare(strict_types=1);

namespace App\Domains\Categories\Http\Controllers;

use App\Domains\Categories\Models\Tag;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class TagController
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = Tag::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->orderBy('name');

        $kind = $request->query('tag_kind');
        if (is_string($kind) && in_array($kind, ['tag', 'label'], true)) {
            $query->where('tag_kind', $kind);
        }

        $search = $request->query('search');
        if (is_string($search) && trim($search) !== '') {
            $needle = '%'.mb_strtolower(trim($search)).'%';
            $query->whereRaw('LOWER(name) LIKE ?', [$needle]);
        }

        $tags = $query->get();

        $usageCounts = DB::table('taggables')
            ->where('user_id', $user->id)
            ->groupBy('tag_id')
            ->selectRaw('tag_id, COUNT(*) as cnt')
            ->pluck('cnt', 'tag_id');

        $payload = [];
        foreach ($tags as $tag) {
            $payload[] = [
                'id' => $tag->id,
                'name' => $tag->name,
                'slug' => $tag->slug,
                'tag_kind' => $tag->tag_kind,
                'color_token' => $tag->color_token,
                'icon_key' => $tag->icon_key,
                'is_archived' => $tag->is_archived,
                'usage_count' => (int) ($usageCounts->get($tag->id) ?? 0),
                'created_at' => $tag->created_at->toIso8601String(),
            ];
        }

        return ApiResponder::ok($payload);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:64'],
            'tag_kind' => ['sometimes', 'string', 'in:tag,label'],
            'color_token' => ['sometimes', 'string', 'max:32'],
            'icon_key' => ['nullable', 'string', 'max:64'],
        ]);

        $name = trim((string) $validated['name']);
        $slug = Str::slug($name);
        if ($slug === '') {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Tag name must contain alphanumeric characters.',
                422,
                ['name' => ['Tag name is invalid.']],
            );
        }

        $exists = Tag::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('slug', $slug)
            ->exists();

        if ($exists) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'A tag or label with this name already exists.',
                422,
                ['name' => ['Tag name has already been taken.']],
            );
        }

        $tag = Tag::query()->withoutTenantScope()->create([
            'user_id' => $user->id,
            'name' => $name,
            'slug' => $slug,
            'tag_kind' => isset($validated['tag_kind']) ? (string) $validated['tag_kind'] : 'tag',
            'color_token' => isset($validated['color_token']) ? trim((string) $validated['color_token']) : '#7934f3',
            'icon_key' => isset($validated['icon_key']) && is_string($validated['icon_key']) ? trim($validated['icon_key']) : null,
            'is_archived' => false,
        ]);

        return ApiResponder::created([
            'id' => $tag->id,
            'name' => $tag->name,
            'slug' => $tag->slug,
            'tag_kind' => $tag->tag_kind,
            'color_token' => $tag->color_token,
            'icon_key' => $tag->icon_key,
            'is_archived' => $tag->is_archived,
            'usage_count' => 0,
            'created_at' => $tag->created_at->toIso8601String(),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var Tag|null $tag */
        $tag = Tag::query()->withoutTenantScope()->find($id);
        if ($tag === null || Gate::denies('update', $tag)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'The requested tag was not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:64'],
            'tag_kind' => ['sometimes', 'string', 'in:tag,label'],
            'color_token' => ['sometimes', 'string', 'max:32'],
            'icon_key' => ['nullable', 'string', 'max:64'],
            'is_archived' => ['sometimes', 'boolean'],
        ]);

        if (isset($validated['name'])) {
            $name = trim((string) $validated['name']);
            $slug = Str::slug($name);
            $duplicate = Tag::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->where('slug', $slug)
                ->where('id', '!=', $tag->id)
                ->exists();

            if ($duplicate) {
                throw new FinoraDomainException(
                    ErrorCode::VALIDATION_FAILED,
                    'Another tag with this name already exists.',
                    422,
                    ['name' => ['Tag name has already been taken.']],
                );
            }

            $validated['name'] = $name;
            $validated['slug'] = $slug;
        }

        $tag->fill($validated)->save();

        $usageCount = (int) DB::table('taggables')
            ->where('user_id', $user->id)
            ->where('tag_id', $tag->id)
            ->count();

        return ApiResponder::ok([
            'id' => $tag->id,
            'name' => $tag->name,
            'slug' => $tag->slug,
            'tag_kind' => $tag->tag_kind,
            'color_token' => $tag->color_token,
            'icon_key' => $tag->icon_key,
            'is_archived' => $tag->is_archived,
            'usage_count' => $usageCount,
            'created_at' => $tag->created_at->toIso8601String(),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        /** @var Tag|null $tag */
        $tag = Tag::query()->withoutTenantScope()->find($id);
        if ($tag === null || Gate::denies('delete', $tag)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'The requested tag was not found.', 404);
        }

        DB::transaction(function () use ($tag): void {
            DB::table('taggables')->where('tag_id', $tag->id)->delete();
            $tag->delete();
        });

        return ApiResponder::ok(['deleted' => true]);
    }
}
