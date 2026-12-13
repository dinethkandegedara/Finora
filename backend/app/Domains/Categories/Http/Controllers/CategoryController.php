<?php

declare(strict_types=1);

namespace App\Domains\Categories\Http\Controllers;

use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Http\Requests\MergeCategoryRequest;
use App\Domains\Categories\Http\Requests\StoreCategoryRequest;
use App\Domains\Categories\Http\Requests\UpdateCategoryRequest;
use App\Domains\Categories\Models\Category;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Categories\Services\CategorySummaryService;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CategoryController
{
    public function __construct(
        private readonly CategoryManagementService $categoryService,
        private readonly CategorySummaryService $summaryService,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'domain_type' => ['required', 'string', 'in:income,expense,asset,liability'],
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'compare_prior' => ['sometimes', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();

        return ApiResponder::ok($this->summaryService->getTreeSummary(
            $user,
            CategoryDomainType::from((string) $validated['domain_type']),
            (string) $validated['date_from'],
            (string) $validated['date_to'],
            (bool) ($validated['compare_prior'] ?? false),
        ));
    }

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $domainType = is_string($request->query('domain_type')) ? trim($request->query('domain_type')) : null;
        $includeArchived = $request->boolean('include_archived');
        $view = $request->query('view') === 'flat' ? 'flat' : 'tree';

        return ApiResponder::ok(
            $this->categoryService->list($user, $domainType, $includeArchived, $view),
        );
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $category = $this->categoryService->create($user, $request->validated());

        return ApiResponder::created($this->categoryService->serializeCategory($category));
    }

    public function update(UpdateCategoryRequest $request, int $id): JsonResponse
    {
        /** @var Category|null $category */
        $category = Category::query()->withoutTenantScope()->find($id);
        if ($category === null || Gate::denies('update', $category)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'The requested category was not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        $updated = $this->categoryService->update($user, $category, $request->validated());

        return ApiResponder::ok($this->categoryService->serializeCategory($updated));
    }

    public function reorder(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'min:1'],
            'items.*.sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
        ]);

        /** @var User $user */
        $user = $request->user();
        /** @var list<array{id: int, sort_order: int}> $items */
        $items = array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'sort_order' => (int) $row['sort_order']],
            is_array($validated['items']) ? $validated['items'] : [],
        );

        $this->categoryService->reorder($user, $items);

        return ApiResponder::ok(['reordered' => true]);
    }

    public function archive(Request $request, int $id): JsonResponse
    {
        /** @var Category|null $category */
        $category = Category::query()->withoutTenantScope()->find($id);
        if ($category === null || Gate::denies('archive', $category)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'The requested category was not found.', 404);
        }

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'cascade_children' => ['sometimes', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $archived = $this->categoryService->archive($user, $category, (bool) ($validated['cascade_children'] ?? false));

        return ApiResponder::ok($this->categoryService->serializeCategory($archived));
    }

    public function unarchive(Request $request, int $id): JsonResponse
    {
        /** @var Category|null $category */
        $category = Category::query()->withoutTenantScope()->find($id);
        if ($category === null || Gate::denies('archive', $category)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'The requested category was not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        $restored = $this->categoryService->unarchive($user, $category);

        return ApiResponder::ok($this->categoryService->serializeCategory($restored));
    }

    public function merge(MergeCategoryRequest $request, int $id): JsonResponse
    {
        /** @var Category|null $source */
        $source = Category::query()->withoutTenantScope()->find($id);
        if ($source === null || Gate::denies('merge', $source)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'The requested category was not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        $target = $this->categoryService->merge($user, $source, (int) $validated['target_category_id']);

        return ApiResponder::ok($this->categoryService->serializeCategory($target));
    }
}
