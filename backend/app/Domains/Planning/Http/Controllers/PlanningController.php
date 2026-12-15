<?php

declare(strict_types=1);

namespace App\Domains\Planning\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Planning\Services\CashFlowProjectionService;
use App\Domains\Planning\Services\DebtPayoffPlannerService;
use App\Domains\Planning\Services\SafetyMarginService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PlanningController extends Controller
{
    public function __construct(
        private readonly CashFlowProjectionService $cashFlowService,
        private readonly SafetyMarginService $safetyMarginService,
        private readonly DebtPayoffPlannerService $debtPayoffService,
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

    public function debtPayoff(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'extra_monthly_payment' => ['sometimes', 'numeric', 'min:0'],
        ]);

        $extra = isset($validated['extra_monthly_payment'])
            ? (string) $validated['extra_monthly_payment']
            : '0.0000';

        return response()->json([
            'data' => $this->debtPayoffService->compareStrategies($user, $extra),
        ]);
    }

    public function getSafetyRules(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $this->safetyMarginService->evaluateMargin($user),
        ]);
    }

    public function updateSafetyRules(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'min_liquid_balance_base' => ['sometimes', 'numeric', 'min:0'],
            'warning_buffer_days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'max_debt_to_income_percent' => ['sometimes', 'numeric', 'min:5', 'max:100'],
            'min_emergency_months' => ['sometimes', 'integer', 'min:1', 'max:24'],
        ]);

        $this->safetyMarginService->updateRule($user, $validated);

        return response()->json([
            'data' => $this->safetyMarginService->evaluateMargin($user),
        ]);
    }
}
