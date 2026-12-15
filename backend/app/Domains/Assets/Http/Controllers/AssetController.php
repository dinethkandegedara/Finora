<?php

declare(strict_types=1);

namespace App\Domains\Assets\Http\Controllers;

use App\Domains\Assets\Http\Requests\StoreAssetRequest;
use App\Domains\Assets\Http\Requests\UpdateAssetRequest;
use App\Domains\Assets\Http\Resources\AssetResource;
use App\Domains\Assets\Models\Asset;
use App\Domains\Assets\Services\AssetDisposalService;
use App\Domains\Assets\Services\AssetLiabilityCouplingService;
use App\Domains\Assets\Services\AssetManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Models\Liability;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AssetController
{
    public function __construct(
        private readonly AssetManagementService $service,
        private readonly AssetLiabilityCouplingService $couplingService,
        private readonly AssetDisposalService $disposalService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = Asset::query()
            ->withoutTenantScope()
            ->with(['linkedLiabilities', 'investmentHolding'])
            ->where('user_id', $user->id)
            ->orderByDesc('created_at');

        if ($request->filled('asset_type')) {
            $query->where('asset_type', (string) $request->query('asset_type'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }
        if ($request->filled('pledge_status')) {
            $query->where('pledge_status', (string) $request->query('pledge_status'));
        }
        if ($request->has('is_liquid')) {
            $query->where('is_liquid', $request->boolean('is_liquid'));
        }

        $items = $query->get()->map(static fn (Asset $a): array => AssetResource::serialize($a, true))->values()->all();

        return ApiResponder::ok($items);
    }

    public function store(StoreAssetRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $asset = $this->service->create($user, $validated);

        return ApiResponder::created(AssetResource::serialize($asset, true));
    }

    public function show(int $id): JsonResponse
    {
        /** @var Asset|null $asset */
        $asset = Asset::query()
            ->withoutTenantScope()
            ->with(['valuations', 'linkedLiabilities', 'investmentHolding'])
            ->find($id);

        if ($asset === null || Gate::denies('view', $asset)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Asset not found.', 404);
        }

        return ApiResponder::ok(AssetResource::serialize($asset, true));
    }

    public function update(UpdateAssetRequest $request, int $id): JsonResponse
    {
        /** @var Asset|null $asset */
        $asset = Asset::query()->withoutTenantScope()->find($id);
        if ($asset === null || Gate::denies('update', $asset)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Asset not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $updated = $this->service->update($user, $asset, $validated);

        return ApiResponder::ok(AssetResource::serialize($updated, true));
    }

    public function equity(int $id): JsonResponse
    {
        /** @var Asset|null $asset */
        $asset = Asset::query()->withoutTenantScope()->find($id);
        if ($asset === null || Gate::denies('view', $asset)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Asset not found.', 404);
        }

        return ApiResponder::ok($this->couplingService->equitySummary($asset));
    }

    public function linkLiability(Request $request, int $id): JsonResponse
    {
        /** @var Asset|null $asset */
        $asset = Asset::query()->withoutTenantScope()->find($id);
        if ($asset === null || Gate::denies('update', $asset)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Asset not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'liability_id' => ['required', 'integer'],
        ]);

        /** @var Liability|null $liability */
        $liability = Liability::query()->withoutTenantScope()->where('user_id', $user->id)->find((int) $v['liability_id']);
        if ($liability === null) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Liability not found.', 404);
        }

        return ApiResponder::ok($this->couplingService->linkLiability($user, $asset, $liability));
    }

    public function unlinkLiability(Request $request, int $id, int $liabilityId): JsonResponse
    {
        /** @var Asset|null $asset */
        $asset = Asset::query()->withoutTenantScope()->find($id);
        if ($asset === null || Gate::denies('update', $asset)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Asset not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var Liability|null $liability */
        $liability = Liability::query()->withoutTenantScope()->where('user_id', $user->id)->find($liabilityId);
        if ($liability === null) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Liability not found.', 404);
        }

        $this->couplingService->unlinkLiability($user, $asset, $liability);

        return ApiResponder::ok($this->couplingService->equitySummary($asset->refresh()));
    }

    public function dispose(Request $request, int $id): JsonResponse
    {
        /** @var Asset|null $asset */
        $asset = Asset::query()->withoutTenantScope()->find($id);
        if ($asset === null || Gate::denies('update', $asset)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Asset not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'disposal_date' => ['required', 'date_format:Y-m-d'],
            'sale_price' => ['required', 'numeric', 'min:0'],
            'selling_costs' => ['sometimes', 'numeric', 'min:0'],
            'receiving_account_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        return ApiResponder::ok($this->disposalService->dispose($user, $asset, $v));
    }

    public function costs(int $id): JsonResponse
    {
        /** @var Asset|null $asset */
        $asset = Asset::query()->withoutTenantScope()->find($id);
        if ($asset === null || Gate::denies('view', $asset)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Asset not found.', 404);
        }

        return ApiResponder::ok($this->disposalService->costOfOwnershipSummary($asset));
    }
}
