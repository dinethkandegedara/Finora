<?php

declare(strict_types=1);

namespace App\Domains\Assets\Http\Controllers;

use App\Domains\Assets\Services\NetWorthEngineService;
use App\Domains\Identity\Models\User;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NetWorthController
{
    public function __construct(
        private readonly NetWorthEngineService $service,
    ) {}

    public function current(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponder::ok($this->service->calculateCurrent($user));
    }

    public function history(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $limit = (int) $request->query('limit', '24');

        return ApiResponder::ok($this->service->history($user, $limit));
    }

    public function captureSnapshot(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $v */
        $v = $request->validate([
            'snapshot_date' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        $snap = $this->service->captureSnapshot(
            $user,
            isset($v['snapshot_date']) ? (string) $v['snapshot_date'] : null,
        );

        return ApiResponder::created([
            'id' => $snap->id,
            'snapshot_date' => $snap->snapshot_date->toDateString(),
            'net_worth_base' => $snap->net_worth_base,
            'liquid_net_worth_base' => $snap->liquid_net_worth_base,
        ]);
    }
}
