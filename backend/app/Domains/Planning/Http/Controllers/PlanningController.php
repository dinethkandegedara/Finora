<?php

declare(strict_types=1);

namespace App\Domains\Planning\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Planning\Services\CashFlowProjectionService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PlanningController extends Controller
{
    public function __construct(
        private readonly CashFlowProjectionService $cashFlowService,
    ) {}

    public function cashFlow(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'granularity' => ['sometimes', Rule::in(['daily', 'weekly', 'monthly'])],
            'horizon_days' => ['sometimes', 'integer', 'min:7', 'max:365'],
        ]);

        $granularity = (string) ($validated['granularity'] ?? 'monthly');
        $horizonDays = isset($validated['horizon_days']) ? (int) $validated['horizon_days'] : 90;

        return response()->json([
            'data' => $this->cashFlowService->project($user, $granularity, $horizonDays),
        ]);
    }
}
