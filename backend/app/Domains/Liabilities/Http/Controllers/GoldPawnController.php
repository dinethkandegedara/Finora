<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Http\Requests\RedeemGoldPawnRequest;
use App\Domains\Liabilities\Http\Requests\RenewGoldPawnRequest;
use App\Domains\Liabilities\Http\Requests\StoreGoldPawnRequest;
use App\Domains\Liabilities\Models\PawnPledge;
use App\Domains\Liabilities\Services\GoldPawnService;
use App\Shared\Enums\ErrorCode;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class GoldPawnController
{
    public function __construct(
        private readonly GoldPawnService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $status = $request->filled('status') ? (string) $request->query('status') : null;

        return ApiResponder::ok($this->service->summaryAndList($user, $status));
    }

    public function store(StoreGoldPawnRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $pledge = $this->service->create($user, $validated);
        $quote = $this->service->redemptionQuote($pledge, Carbon::today()->toDateString());

        return ApiResponder::created($this->service->serializePledge($pledge, $quote));
    }

    public function show(int $id): JsonResponse
    {
        /** @var PawnPledge|null $pledge */
        $pledge = PawnPledge::query()
            ->withoutTenantScope()
            ->with(['liability', 'items', 'renewals'])
            ->find($id);

        if ($pledge === null || Gate::denies('view', $pledge)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Gold pawn pledge not found.', 404);
        }

        $quote = $this->service->redemptionQuote($pledge, Carbon::today()->toDateString());

        return ApiResponder::ok($this->service->serializePledge($pledge, $quote));
    }

    public function redemptionQuote(Request $request, int $id): JsonResponse
    {
        /** @var PawnPledge|null $pledge */
        $pledge = PawnPledge::query()->withoutTenantScope()->with('liability')->find($id);
        if ($pledge === null || Gate::denies('view', $pledge)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Gold pawn pledge not found.', 404);
        }

        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'redemption_date' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        $date = isset($v['redemption_date']) ? (string) $v['redemption_date'] : Carbon::today()->toDateString();

        return ApiResponder::ok($this->service->redemptionQuote($pledge, $date));
    }

    public function renew(RenewGoldPawnRequest $request, int $id): JsonResponse
    {
        /** @var PawnPledge|null $pledge */
        $pledge = PawnPledge::query()->withoutTenantScope()->with('liability')->find($id);
        if ($pledge === null || Gate::denies('update', $pledge)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Gold pawn pledge not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $updated = $this->service->renew($user, $pledge, $validated);
        $quote = $this->service->redemptionQuote($updated, (string) $validated['renewal_date']);

        return ApiResponder::ok($this->service->serializePledge($updated, $quote));
    }

    public function redeem(RedeemGoldPawnRequest $request, int $id): JsonResponse
    {
        /** @var PawnPledge|null $pledge */
        $pledge = PawnPledge::query()->withoutTenantScope()->with('liability')->find($id);
        if ($pledge === null || Gate::denies('update', $pledge)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'Gold pawn pledge not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $redeemed = $this->service->redeem($user, $pledge, $validated);

        return ApiResponder::ok($this->service->serializePledge($redeemed));
    }
}
