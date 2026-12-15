<?php

declare(strict_types=1);

namespace App\Domains\Assets\Http\Controllers;

use App\Domains\Assets\Enums\AssetType;
use App\Domains\Assets\Enums\CostBasisMethod;
use App\Domains\Assets\Models\InvestmentHolding;
use App\Domains\Assets\Services\InvestmentPortfolioService;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class InvestmentController
{
    public function __construct(
        private readonly InvestmentPortfolioService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponder::ok($this->service->listHoldings($user));
    }

    public function buy(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'holding_id' => ['nullable', 'integer', Rule::exists('investment_holdings', 'id')->where('user_id', $user->id)],
            'financial_account_id' => ['required', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'name' => ['nullable', 'string', 'max:140'],
            'asset_type' => ['sometimes', 'string', Rule::in([AssetType::STOCK->value, AssetType::BOND->value, AssetType::MUTUAL_FUND->value, AssetType::CRYPTOCURRENCY->value])],
            'ticker_symbol' => ['nullable', 'string', 'max:32'],
            'exchange_name' => ['nullable', 'string', 'max:64'],
            'cost_basis_method' => ['sometimes', 'string', Rule::in(CostBasisMethod::values())],
            'currency_code' => ['sometimes', 'string', 'size:3', 'exists:currencies,code'],
            'trade_date' => ['required', 'date_format:Y-m-d'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_price' => ['required', 'numeric', 'gt:0'],
            'fees_amount' => ['sometimes', 'numeric', 'min:0'],
        ]);

        $holding = $this->service->buy($user, $v);

        return ApiResponder::created($this->service->serializeHolding($holding));
    }

    public function sell(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'holding_id' => ['required', 'integer', Rule::exists('investment_holdings', 'id')->where('user_id', $user->id)],
            'financial_account_id' => ['required', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'trade_date' => ['required', 'date_format:Y-m-d'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_price' => ['required', 'numeric', 'gt:0'],
            'fees_amount' => ['sometimes', 'numeric', 'min:0'],
        ]);

        /** @var InvestmentHolding $holding */
        $holding = InvestmentHolding::query()->withoutTenantScope()->with('asset')->findOrFail((int) $v['holding_id']);
        if (Gate::denies('update', $holding->asset)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Investment holding not found.', 404);
        }

        return ApiResponder::ok($this->service->sell($user, $holding, $v));
    }

    public function updatePrice(Request $request, int $id): JsonResponse
    {
        /** @var InvestmentHolding|null $holding */
        $holding = InvestmentHolding::query()->withoutTenantScope()->with('asset')->find($id);
        if ($holding === null || Gate::denies('update', $holding->asset)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Investment holding not found.', 404);
        }

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'unit_price' => ['required', 'numeric', 'min:0'],
            'price_date' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $updated = $this->service->updatePrice(
            $user,
            $holding,
            (string) $v['unit_price'],
            isset($v['price_date']) ? (string) $v['price_date'] : Carbon::today()->toDateString(),
        );

        return ApiResponder::ok($this->service->serializeHolding($updated));
    }

    public function recordIncome(Request $request, int $id): JsonResponse
    {
        /** @var InvestmentHolding|null $holding */
        $holding = InvestmentHolding::query()->withoutTenantScope()->with('asset')->find($id);
        if ($holding === null || Gate::denies('update', $holding->asset)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Investment holding not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'financial_account_id' => ['required', 'integer', Rule::exists('financial_accounts', 'id')->where('user_id', $user->id)],
            'income_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'gt:0'],
        ]);

        return ApiResponder::created($this->service->recordIncome($user, $holding, $v));
    }
}
