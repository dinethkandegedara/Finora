<?php

declare(strict_types=1);

namespace App\Domains\Categories\Services;

use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Models\LedgerAccount;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Services\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CategoryManagementService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Single-query flat or O(N) in-memory tree fetch (zero N+1 queries).
     *
     * @return list<array<string, mixed>>
     */
    public function list(
        User $user,
        ?string $domainType = null,
        bool $includeArchived = false,
        string $view = 'tree',
    ): array {
        $query = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->orderBy('sort_order')
            ->orderBy('name');

        if ($domainType !== null && $domainType !== '') {
            $query->where('domain_type', $domainType);
        }

        if (! $includeArchived) {
            $query->where('is_archived', false);
        }

        /** @var Collection<int, Category> $rows */
        $rows = $query->get();

        if ($view === 'flat') {
            $flat = [];
            foreach ($rows as $row) {
                $flat[] = $this->serializeCategory($row);
            }

            return $flat;
        }

        // O(N) tree assembly
        /** @var array<int, array<string, mixed>> $nodes */
        $nodes = [];
        foreach ($rows as $row) {
            $item = $this->serializeCategory($row);
            $item['children'] = [];
            $nodes[$row->id] = $item;
        }

        /** @var array<int, list<int>> $childrenMap */
        $childrenMap = [];
        /** @var list<int> $rootIds */
        $rootIds = [];

        foreach ($rows as $row) {
            if ($row->parent_id !== null && isset($nodes[$row->parent_id])) {
                $childrenMap[$row->parent_id][] = $row->id;
            } else {
                $rootIds[] = $row->id;
            }
        }

        $build = function (int $id) use (&$build, &$nodes, $childrenMap): array {
            $node = $nodes[$id];
            $kids = [];
            foreach ($childrenMap[$id] ?? [] as $childId) {
                $kids[] = $build($childId);
            }
            $node['children'] = $kids;

            return $node;
        };

        $tree = [];
        foreach ($rootIds as $rootId) {
            $tree[] = $build($rootId);
        }

        return $tree;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Category
    {
        $domain = CategoryDomainType::from((string) $data['domain_type']);
        $name = trim((string) $data['name']);
        $parentId = isset($data['parent_id']) && $data['parent_id'] !== '' ? (int) $data['parent_id'] : null;

        $depth = 0;
        if ($parentId !== null) {
            $parent = $this->findOwnedCategoryOrFail($user, $parentId);
            if ($parent->domain_type !== $domain) {
                throw new FinoraDomainException(
                    ErrorCode::VALIDATION_FAILED,
                    'Parent category must belong to the same domain type.',
                    422,
                    ['parent_id' => ['Parent category domain type does not match.']],
                );
            }
            if ($parent->is_archived) {
                throw new FinoraDomainException(
                    ErrorCode::CATEGORY_ARCHIVED,
                    'Cannot create a subcategory under an archived parent.',
                    422,
                    ['parent_id' => ['Parent category is archived.']],
                );
            }
            if ($parent->depth >= Category::MAX_DEPTH) {
                throw new FinoraDomainException(
                    ErrorCode::VALIDATION_FAILED,
                    'Maximum category nesting depth (3 levels) exceeded.',
                    422,
                    ['parent_id' => ['Categories can be nested at most 3 levels deep.']],
                );
            }
            $depth = $parent->depth + 1;
        }

        $baseCurrencyRaw = $user->financialProfile()->value('base_currency_code');
        $baseCurrencyCode = is_string($baseCurrencyRaw) && strlen($baseCurrencyRaw) === 3 ? $baseCurrencyRaw : 'USD';

        return DB::transaction(function () use ($user, $domain, $name, $parentId, $depth, $data, $baseCurrencyCode): Category {
            $slug = $this->generateUniqueSlug($user, $domain, $name);
            $ledgerType = $domain->ledgerAccountType();

            $ledgerAccount = LedgerAccount::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'code' => $domain->codePrefix().strtoupper(Str::random(10)),
                'name' => $name,
                'account_type' => $ledgerType,
                'normal_balance' => $ledgerType->normalBalance(),
                'currency_code' => $baseCurrencyCode,
                'system_key' => null,
                'is_system' => false,
                'is_active' => true,
            ]);

            $category = Category::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'ledger_account_id' => $ledgerAccount->id,
                'parent_id' => $parentId,
                'domain_type' => $domain,
                'name' => $name,
                'slug' => $slug,
                'icon_key' => isset($data['icon_key']) && is_string($data['icon_key']) ? trim($data['icon_key']) : 'zmdi-label',
                'color_token' => isset($data['color_token']) && is_string($data['color_token']) ? trim($data['color_token']) : '#14b6ff',
                'description' => isset($data['description']) && is_string($data['description']) ? trim($data['description']) : null,
                'depth' => $depth,
                'sort_order' => isset($data['sort_order']) ? (int) $data['sort_order'] : 0,
                'is_system' => false,
                'is_archived' => false,
                'archived_at' => null,
            ]);

            $this->auditLogger->record(
                eventType: 'category.created',
                userId: $user->id,
                auditableType: Category::class,
                auditableId: $category->id,
                newValues: ['name' => $category->name, 'domain_type' => $domain->value, 'parent_id' => $parentId],
            );

            return $category->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, Category $category, array $data): Category
    {
        if (isset($data['domain_type']) && (string) $data['domain_type'] !== $category->domain_type->value) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Category domain type cannot be changed after creation.',
                422,
                ['domain_type' => ['Domain type is immutable after category creation.']],
            );
        }

        return DB::transaction(function () use ($user, $category, $data): Category {
            $newParentId = $category->parent_id;
            $parentChanged = array_key_exists('parent_id', $data);
            $newDepth = $category->depth;

            if ($parentChanged) {
                $rawParent = $data['parent_id'];
                $newParentId = ($rawParent !== null && $rawParent !== '') ? (int) $rawParent : null;

                if ($newParentId === $category->id) {
                    throw new FinoraDomainException(
                        ErrorCode::CATEGORY_CYCLE_DETECTED,
                        'A category cannot be its own parent.',
                        422,
                        ['parent_id' => ['Circular parent reference detected.']],
                    );
                }

                $descendantIds = $this->getDescendantIds($user, $category->id);
                if ($newParentId !== null && in_array($newParentId, $descendantIds, true)) {
                    throw new FinoraDomainException(
                        ErrorCode::CATEGORY_CYCLE_DETECTED,
                        'Cannot move a category under one of its own descendants.',
                        422,
                        ['parent_id' => ['Circular parent reference detected.']],
                    );
                }

                if ($newParentId !== null) {
                    $newParent = $this->findOwnedCategoryOrFail($user, $newParentId);
                    if ($newParent->domain_type !== $category->domain_type) {
                        throw new FinoraDomainException(
                            ErrorCode::VALIDATION_FAILED,
                            'Cannot move a category into a parent of a different domain type.',
                            422,
                            ['parent_id' => ['Cross-domain reparenting is forbidden.']],
                        );
                    }
                    $newDepth = $newParent->depth + 1;
                } else {
                    $newDepth = 0;
                }

                $subtreeHeight = $this->getSubtreeHeight($user, $category->id);
                if ($newDepth + $subtreeHeight > Category::MAX_DEPTH) {
                    throw new FinoraDomainException(
                        ErrorCode::VALIDATION_FAILED,
                        'Reparenting would exceed the maximum nesting depth of 3 levels.',
                        422,
                        ['parent_id' => ['Maximum hierarchy depth (3 levels) exceeded.']],
                    );
                }
            }

            $updatable = [];
            if (isset($data['name']) && is_string($data['name'])) {
                $updatable['name'] = trim($data['name']);
            }
            if (isset($data['icon_key']) && is_string($data['icon_key'])) {
                $updatable['icon_key'] = trim($data['icon_key']);
            }
            if (isset($data['color_token']) && is_string($data['color_token'])) {
                $updatable['color_token'] = trim($data['color_token']);
            }
            if (array_key_exists('description', $data)) {
                $updatable['description'] = is_string($data['description']) && trim($data['description']) !== ''
                    ? trim($data['description'])
                    : null;
            }
            if (isset($data['sort_order'])) {
                $updatable['sort_order'] = (int) $data['sort_order'];
            }
            if ($parentChanged) {
                $updatable['parent_id'] = $newParentId;
                $updatable['depth'] = $newDepth;
            }

            if ($updatable !== []) {
                $category->fill($updatable)->save();
            }

            if ($parentChanged) {
                $this->recalculateDescendantDepths($user, $category->id, $newDepth);
            }

            if (isset($updatable['name'])) {
                $category->ledgerAccount()->update(['name' => $updatable['name']]);
            }

            return $category->refresh();
        });
    }

    /**
     * @param  list<array{id: int, sort_order: int}>  $items
     */
    public function reorder(User $user, array $items): void
    {
        DB::transaction(function () use ($user, $items): void {
            foreach ($items as $item) {
                Category::query()
                    ->withoutTenantScope()
                    ->where('user_id', $user->id)
                    ->where('id', $item['id'])
                    ->update(['sort_order' => $item['sort_order']]);
            }
        });
    }

    public function archive(User $user, Category $category, bool $cascadeChildren = false): Category
    {
        $activeChildren = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('parent_id', $category->id)
            ->where('is_archived', false)
            ->exists();

        if ($activeChildren && ! $cascadeChildren) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Category has active subcategories. Pass cascade_children=true to archive them together.',
                422,
                ['cascade_children' => ['Active subcategories exist under this category.']],
            );
        }

        return DB::transaction(function () use ($user, $category, $cascadeChildren): Category {
            $idsToArchive = [$category->id];
            if ($cascadeChildren) {
                $idsToArchive = array_merge($idsToArchive, $this->getDescendantIds($user, $category->id));
            }

            $now = now();
            Category::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->whereIn('id', $idsToArchive)
                ->update(['is_archived' => true, 'archived_at' => $now]);

            $ledgerIds = Category::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->whereIn('id', $idsToArchive)
                ->pluck('ledger_account_id')
                ->all();

            if ($ledgerIds !== []) {
                LedgerAccount::query()
                    ->withoutTenantScope()
                    ->whereIn('id', $ledgerIds)
                    ->update(['is_active' => false]);
            }

            $this->auditLogger->record(
                eventType: 'category.archived',
                userId: $user->id,
                auditableType: Category::class,
                auditableId: $category->id,
                newValues: ['archived_ids' => $idsToArchive],
            );

            return $category->refresh();
        });
    }

    public function unarchive(User $user, Category $category): Category
    {
        if ($category->parent_id !== null) {
            $parent = $this->findOwnedCategoryOrFail($user, $category->parent_id);
            if ($parent->is_archived) {
                throw new FinoraDomainException(
                    ErrorCode::CATEGORY_ARCHIVED,
                    'Restore the parent category before restoring this subcategory.',
                    422,
                    ['parent_id' => ['Parent category is currently archived.']],
                );
            }
        }

        return DB::transaction(function () use ($user, $category): Category {
            $category->forceFill([
                'is_archived' => false,
                'archived_at' => null,
            ])->save();

            $category->ledgerAccount()->update(['is_active' => true]);

            $this->auditLogger->record(
                eventType: 'category.unarchived',
                userId: $user->id,
                auditableType: Category::class,
                auditableId: $category->id,
            );

            return $category->refresh();
        });
    }

    public function merge(User $user, Category $source, int $targetCategoryId): Category
    {
        if ($source->id === $targetCategoryId) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Cannot merge a category into itself.',
                422,
                ['target_category_id' => ['Target category must be different from source category.']],
            );
        }

        $target = $this->findOwnedCategoryOrFail($user, $targetCategoryId);

        if ($target->domain_type !== $source->domain_type) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Source and target categories must belong to the same domain type.',
                422,
                ['target_category_id' => ['Cannot merge across different domain types.']],
            );
        }

        if ($target->is_archived) {
            throw new FinoraDomainException(
                ErrorCode::CATEGORY_ARCHIVED,
                'Cannot merge into an archived target category.',
                422,
                ['target_category_id' => ['Target category is archived.']],
            );
        }

        $sourceDescendants = $this->getDescendantIds($user, $source->id);
        if (in_array($target->id, $sourceDescendants, true)) {
            throw new FinoraDomainException(
                ErrorCode::CATEGORY_CYCLE_DETECTED,
                'Cannot merge a parent category into one of its own descendants.',
                422,
                ['target_category_id' => ['Circular merge target detected.']],
            );
        }

        return DB::transaction(function () use ($user, $source, $target): Category {
            $directChildren = Category::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->where('parent_id', $source->id)
                ->get();

            foreach ($directChildren as $child) {
                $childSubtreeHeight = $this->getSubtreeHeight($user, $child->id);
                $targetChildDepth = $target->depth + 1;
                if ($targetChildDepth + $childSubtreeHeight > Category::MAX_DEPTH) {
                    // Flatten child under target's parent if target is already depth 2
                    $fallbackParentId = $target->parent_id;
                    $fallbackDepth = $target->depth;
                    $child->forceFill(['parent_id' => $fallbackParentId, 'depth' => $fallbackDepth])->save();
                    $this->recalculateDescendantDepths($user, $child->id, $fallbackDepth);
                } else {
                    $child->forceFill(['parent_id' => $target->id, 'depth' => $targetChildDepth])->save();
                    $this->recalculateDescendantDepths($user, $child->id, $targetChildDepth);
                }
            }

            // Reassign categorization_rules if table exists (Phase 08 S05)
            if (DB::getSchemaBuilder()->hasTable('categorization_rules')) {
                DB::table('categorization_rules')
                    ->where('user_id', $user->id)
                    ->where('assign_category_id', $source->id)
                    ->update(['assign_category_id' => $target->id]);
            }

            // Archive source category
            $source->forceFill([
                'is_archived' => true,
                'archived_at' => now(),
            ])->save();
            $source->ledgerAccount()->update(['is_active' => false]);

            $this->auditLogger->record(
                eventType: 'category.merged',
                userId: $user->id,
                auditableType: Category::class,
                auditableId: $source->id,
                newValues: ['merged_into_category_id' => $target->id],
            );

            return $target->refresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeCategory(Category $category): array
    {
        return [
            'id' => $category->id,
            'ledger_account_id' => $category->ledger_account_id,
            'parent_id' => $category->parent_id,
            'domain_type' => $category->domain_type->value,
            'name' => $category->name,
            'slug' => $category->slug,
            'icon_key' => $category->icon_key,
            'color_token' => $category->color_token,
            'description' => $category->description,
            'depth' => $category->depth,
            'sort_order' => $category->sort_order,
            'is_system' => $category->is_system,
            'is_archived' => $category->is_archived,
            'archived_at' => $category->archived_at?->toIso8601String(),
        ];
    }

    private function findOwnedCategoryOrFail(User $user, int $id): Category
    {
        /** @var Category|null $cat */
        $cat = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->find($id);

        if ($cat === null) {
            throw new FinoraDomainException(
                ErrorCode::NOT_FOUND,
                'The referenced category was not found.',
                404,
            );
        }

        return $cat;
    }

    /**
     * @return list<int>
     */
    private function getDescendantIds(User $user, int $rootId): array
    {
        $all = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->get(['id', 'parent_id']);

        $byParent = [];
        foreach ($all as $row) {
            if ($row->parent_id !== null) {
                $byParent[$row->parent_id][] = $row->id;
            }
        }

        $result = [];
        $queue = $byParent[$rootId] ?? [];
        while ($queue !== []) {
            $curr = array_shift($queue);
            $result[] = $curr;
            foreach ($byParent[$curr] ?? [] as $kid) {
                $queue[] = $kid;
            }
        }

        return $result;
    }

    private function getSubtreeHeight(User $user, int $rootId): int
    {
        $all = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->get(['id', 'parent_id']);

        $byParent = [];
        foreach ($all as $row) {
            if ($row->parent_id !== null) {
                $byParent[$row->parent_id][] = $row->id;
            }
        }

        $heightOf = function (int $id) use (&$heightOf, $byParent): int {
            $kids = $byParent[$id] ?? [];
            if ($kids === []) {
                return 0;
            }
            $max = 0;
            foreach ($kids as $kid) {
                $max = max($max, 1 + $heightOf($kid));
            }

            return $max;
        };

        return $heightOf($rootId);
    }

    private function recalculateDescendantDepths(User $user, int $parentId, int $parentDepth): void
    {
        $children = Category::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('parent_id', $parentId)
            ->get();

        foreach ($children as $child) {
            $childDepth = $parentDepth + 1;
            $child->forceFill(['depth' => $childDepth])->save();
            $this->recalculateDescendantDepths($user, $child->id, $childDepth);
        }
    }

    private function generateUniqueSlug(User $user, CategoryDomainType $domain, string $name): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $counter = 2;

        while (
            Category::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->where('domain_type', $domain->value)
                ->where('slug', $slug)
                ->exists()
        ) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}
