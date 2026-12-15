<?php

declare(strict_types=1);

namespace App\Domains\Planning\Http\Controllers;

use App\Domains\Identity\Models\User;
use App\Domains\Planning\Models\FinancialScenario;
use App\Domains\Planning\Models\ScenarioAdjustment;
use App\Domains\Planning\Services\ScenarioComparisonService;
use App\Http\Controllers\Controller;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class ScenarioController extends Controller
{
    public function __construct(
        private readonly ScenarioComparisonService $comparisonService,
    ) {}

    public function compare(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'scenario_ids' => ['required', 'array', 'min:1', 'max:3'],
            'scenario_ids.*' => ['integer'],
            'horizon_days' => ['sometimes', 'integer', 'min:7', 'max:365'],
        ]);

        /** @var list<int> $ids */
        $ids = array_values(array_map('intval', $validated['scenario_ids']));
        $horizon = isset($validated['horizon_days']) ? (int) $validated['horizon_days'] : 90;

        return response()->json([
            'data' => $this->comparisonService->compare($user, $ids, $horizon),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $scenarios = FinancialScenario::query()
            ->where('user_id', $user->id)
            ->with('adjustments')
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $scenarios]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:2000'],
            'horizon_days' => ['sometimes', 'integer', 'min:7', 'max:365'],
            'adjustments' => ['required', 'array', 'min:1'],
            'adjustments.*.title' => ['required', 'string', 'max:140'],
            'adjustments.*.direction' => ['required', Rule::in(['inflow', 'outflow'])],
            'adjustments.*.amount' => ['required', 'numeric', 'min:0.01'],
            'adjustments.*.frequency' => ['sometimes', Rule::in(['once', 'monthly'])],
            'adjustments.*.effective_date' => ['required', 'date_format:Y-m-d'],
        ]);

        $scenario = DB::transaction(function () use ($user, $validated): FinancialScenario {
            $scen = FinancialScenario::query()->create([
                'user_id' => $user->id,
                'name' => (string) $validated['name'],
                'description' => isset($validated['description']) ? (string) $validated['description'] : null,
                'horizon_days' => (int) ($validated['horizon_days'] ?? 90),
            ]);

            /** @var list<array<string, mixed>> $adjustments */
            $adjustments = $validated['adjustments'];
            foreach ($adjustments as $adj) {
                ScenarioAdjustment::query()->create([
                    'user_id' => $user->id,
                    'financial_scenario_id' => $scen->id,
                    'title' => (string) $adj['title'],
                    'direction' => (string) $adj['direction'],
                    'amount' => BigDecimal::of((string) $adj['amount'])->toScale(4, RoundingMode::HalfUp)->__toString(),
                    'frequency' => (string) ($adj['frequency'] ?? 'once'),
                    'effective_date' => (string) $adj['effective_date'],
                ]);
            }

            return $scen->fresh('adjustments') ?? $scen;
        });

        return response()->json(['data' => $scenario], 201);
    }

    public function show(FinancialScenario $scenario): JsonResponse
    {
        Gate::authorize('view', $scenario);
        $scenario->load('adjustments');

        return response()->json(['data' => $scenario]);
    }

    public function destroy(FinancialScenario $scenario): JsonResponse
    {
        Gate::authorize('delete', $scenario);
        $scenario->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}
