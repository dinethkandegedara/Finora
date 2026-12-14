<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Http\Controllers;

use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Expenses\Models\Merchant;
use App\Domains\Expenses\Services\MerchantService;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MerchantController
{
    public function __construct(
        private readonly MerchantService $merchantService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $search = is_string($request->query('search')) ? $request->query('search') : null;

        return ApiResponder::ok($this->merchantService->list($user, $search));
    }

    public function top(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $dateFrom = is_string($request->query('date_from')) ? $request->query('date_from') : null;
        $dateTo = is_string($request->query('date_to')) ? $request->query('date_to') : null;
        $limit = (int) $request->query('limit', '10');

        return ApiResponder::ok($this->merchantService->topMerchants($user, $dateFrom, $dateTo, $limit));
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'default_category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('user_id', $user->id)
                    ->where('domain_type', CategoryDomainType::EXPENSE->value),
            ],
            'website_url' => ['nullable', 'url', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $normalized = Merchant::normalizeName((string) $v['name']);
        $exists = Merchant::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('normalized_name', $normalized)
            ->exists();

        if ($exists) {
            return ApiResponder::error(
                ErrorCode::VALIDATION_FAILED,
                'A merchant with this name already exists.',
                422,
                ['name' => ['A merchant with this name already exists.']],
            );
        }

        $merchant = Merchant::query()->create([
            'user_id' => $user->id,
            'name' => trim((string) $v['name']),
            'normalized_name' => $normalized,
            'default_category_id' => isset($v['default_category_id']) ? (int) $v['default_category_id'] : null,
            'website_url' => isset($v['website_url']) ? (string) $v['website_url'] : null,
            'notes' => isset($v['notes']) ? (string) $v['notes'] : null,
        ]);

        return ApiResponder::created([
            'id' => $merchant->id,
            'name' => $merchant->name,
            'normalized_name' => $merchant->normalized_name,
            'default_category_id' => $merchant->default_category_id,
            'website_url' => $merchant->website_url,
            'notes' => $merchant->notes,
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var Merchant|null $merchant */
        $merchant = Merchant::query()->withoutTenantScope()->find($id);
        if ($merchant === null || Gate::denies('update', $merchant)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Merchant not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'name' => ['sometimes', 'string', 'max:140'],
            'default_category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('user_id', $user->id)
                    ->where('domain_type', CategoryDomainType::EXPENSE->value),
            ],
            'website_url' => ['nullable', 'url', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $merchant->update($v);
        $merchant->refresh();

        return ApiResponder::ok([
            'id' => $merchant->id,
            'name' => $merchant->name,
            'normalized_name' => $merchant->normalized_name,
            'default_category_id' => $merchant->default_category_id,
            'website_url' => $merchant->website_url,
            'notes' => $merchant->notes,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        /** @var Merchant|null $merchant */
        $merchant = Merchant::query()->withoutTenantScope()->find($id);
        if ($merchant === null || Gate::denies('delete', $merchant)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Merchant not found.', 404);
        }

        $merchant->delete();

        return ApiResponder::ok(['deleted' => true, 'id' => $id]);
    }

    public function merge(Request $request, int $id): JsonResponse
    {
        /** @var Merchant|null $source */
        $source = Merchant::query()->withoutTenantScope()->find($id);
        if ($source === null || Gate::denies('update', $source)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Merchant not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        $v = $request->validate([
            'target_merchant_id' => ['required', 'integer', Rule::exists('merchants', 'id')->where('user_id', $user->id)],
        ]);

        /** @var Merchant $target */
        $target = Merchant::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->findOrFail((int) $v['target_merchant_id']);

        $merged = $this->merchantService->merge($user, $source, $target);

        return ApiResponder::ok([
            'id' => $merged->id,
            'name' => $merged->name,
            'merged_source_id' => $id,
        ]);
    }
}
