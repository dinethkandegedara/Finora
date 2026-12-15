<?php

declare(strict_types=1);

namespace App\Domains\Assets\Http\Controllers;

use App\Domains\Assets\Enums\DepreciationMethod;
use App\Domains\Assets\Enums\ValuationMethod;
use App\Domains\Assets\Models\Asset;
use App\Domains\Assets\Services\AssetValuationService;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class AssetValuationController
{
    public function __construct(
        private readonly AssetValuationService $service,
    ) {}

    public function index(int $id): JsonResponse
    {
        /** @var Asset|null $asset */
        $asset = Asset::query()->withoutTenantScope()->find($id);
        if ($asset === null || Gate::denies('view', $asset)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Asset not found.', 404);
        }

        return ApiResponder::ok($this->service->listValuations($asset));
    }

    public function store(Request $request, int $id): JsonResponse
    {
        /** @var Asset|null $asset */
        $asset = Asset::query()->withoutTenantScope()->find($id);
        if ($asset === null || Gate::denies('update', $asset)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Asset not found.', 404);
        }

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'valuation_date' => ['required', 'date_format:Y-m-d'],
            'valued_amount' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $val = $this->service->recordValuation(
            $user,
            $asset,
            (string) $v['valuation_date'],
            (string) $v['valued_amount'],
            isset($v['notes']) ? (string) $v['notes'] : null,
            ValuationMethod::MANUAL,
        );

        return ApiResponder::created([
            'id' => $val->id,
            'valuation_date' => $val->valuation_date->toDateString(),
            'valued_amount' => $val->valued_amount,
            'valuation_method' => $val->valuation_method->value,
            'notes' => $val->notes,
            'current_valuation' => $asset->refresh()->current_valuation,
        ]);
    }

    public function depreciationSchedule(int $id): JsonResponse
    {
        /** @var Asset|null $asset */
        $asset = Asset::query()->withoutTenantScope()->find($id);
        if ($asset === null || Gate::denies('view', $asset)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Asset not found.', 404);
        }

        return ApiResponder::ok([
            'asset_id' => $asset->id,
            'depreciation_method' => $asset->depreciation_method->value,
            'useful_life_months' => $asset->useful_life_months,
            'salvage_value' => $asset->salvage_value,
            'schedule' => $this->service->depreciationSchedule($asset),
        ]);
    }

    public function applyDepreciation(Request $request, int $id): JsonResponse
    {
        /** @var Asset|null $asset */
        $asset = Asset::query()->withoutTenantScope()->find($id);
        if ($asset === null || Gate::denies('update', $asset)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Asset not found.', 404);
        }

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'as_of_date' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        $asOf = isset($v['as_of_date']) ? (string) $v['as_of_date'] : Carbon::today()->toDateString();
        $depreciated = $this->service->calculateDepreciatedValueAsOf($asset, $asOf);
        $method = $asset->depreciation_method === DepreciationMethod::DECLINING_BALANCE
            ? ValuationMethod::DECLINING_BALANCE
            : ValuationMethod::STRAIGHT_LINE;

        /** @var User $user */
        $user = $request->user();
        $val = $this->service->recordValuation($user, $asset, $asOf, $depreciated, 'Scheduled depreciation applied', $method);

        return ApiResponder::created([
            'id' => $val->id,
            'valuation_date' => $val->valuation_date->toDateString(),
            'valued_amount' => $val->valued_amount,
            'valuation_method' => $val->valuation_method->value,
            'current_valuation' => $asset->refresh()->current_valuation,
        ]);
    }
}
