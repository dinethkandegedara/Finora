<?php

declare(strict_types=1);

namespace App\Domains\Activities\Http\Controllers;

use App\Domains\Activities\Enums\ActivityStatus;
use App\Domains\Activities\Enums\ActivityType;
use App\Domains\Activities\Models\IncomeActivity;
use App\Domains\Activities\Services\ActivitySummaryService;
use App\Domains\Activities\Services\ActivityUnitEconomicsService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class ActivityController extends Controller
{
    public function __construct(
        private readonly ActivitySummaryService $summaryService,
        private readonly ActivityUnitEconomicsService $unitEconomicsService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $activities = IncomeActivity::query()
            ->where('user_id', $user->id)
            ->with(['summaries', 'linkedAsset'])
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $activities]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'activity_type' => ['required', Rule::enum(ActivityType::class)],
            'currency_code' => ['required', 'string', 'size:3', 'exists:currencies,code'],
            'linked_asset_id' => [
                'nullable',
                'integer',
                Rule::exists('assets', 'id')->where('user_id', $user->id),
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $activity = IncomeActivity::query()->create([
            'user_id' => $user->id,
            'name' => (string) $validated['name'],
            'activity_type' => ActivityType::from((string) $validated['activity_type']),
            'currency_code' => strtoupper((string) $validated['currency_code']),
            'linked_asset_id' => isset($validated['linked_asset_id']) ? (int) $validated['linked_asset_id'] : null,
            'status' => ActivityStatus::Active,
            'notes' => isset($validated['notes']) ? (string) $validated['notes'] : null,
        ]);

        return response()->json(['data' => $activity], 201);
    }

    public function show(IncomeActivity $activity): JsonResponse
    {
        Gate::authorize('view', $activity);
        $activity->load(['summaries', 'linkedAsset']);

        return response()->json(['data' => $activity]);
    }

    public function update(Request $request, IncomeActivity $activity): JsonResponse
    {
        Gate::authorize('update', $activity);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:140'],
            'status' => ['sometimes', Rule::enum(ActivityStatus::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $activity->fill($validated);
        $activity->save();

        return response()->json(['data' => $activity]);
    }

    public function unitEconomics(IncomeActivity $activity): JsonResponse
    {
        Gate::authorize('view', $activity);

        return response()->json([
            'data' => $this->unitEconomicsService->analyze($activity),
        ]);
    }

    public function logSummary(Request $request, IncomeActivity $activity): JsonResponse
    {
        Gate::authorize('update', $activity);

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'period_start_date' => ['required', 'date_format:Y-m-d'],
            'period_end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start_date'],
            'gross_revenue' => ['required', 'numeric', 'min:0'],
            'operating_costs' => ['sometimes', 'numeric', 'min:0'],
            'distance_km' => ['nullable', 'numeric', 'min:0'],
            'working_hours' => ['nullable', 'numeric', 'min:0'],
            'trip_or_job_count' => ['nullable', 'integer', 'min:0'],
            'post_income_to_account_id' => [
                'nullable',
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $user->id),
            ],
            'income_category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('user_id', $user->id),
            ],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $summary = $this->summaryService->logSummary($user, $activity, $validated);

        return response()->json(['data' => $summary], 201);
    }
}
