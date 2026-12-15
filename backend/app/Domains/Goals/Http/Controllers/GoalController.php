<?php

declare(strict_types=1);

namespace App\Domains\Goals\Http\Controllers;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Goals\Enums\GoalStatus;
use App\Domains\Goals\Enums\GoalType;
use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Goals\Models\GoalMilestone;
use App\Domains\Goals\Services\DebtFreeGoalSyncService;
use App\Domains\Goals\Services\EmergencyFundCalculatorService;
use App\Domains\Goals\Services\GoalEarmarkService;
use App\Domains\Goals\Services\GoalManagementService;
use App\Domains\Goals\Services\GoalMilestoneService;
use App\Domains\Goals\Services\GoalProjectionService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class GoalController extends Controller
{
    public function __construct(
        private readonly GoalManagementService $managementService,
        private readonly GoalEarmarkService $earmarkService,
        private readonly EmergencyFundCalculatorService $emergencyCalculator,
        private readonly DebtFreeGoalSyncService $debtFreeSync,
        private readonly GoalProjectionService $projectionService,
        private readonly GoalMilestoneService $milestoneService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $goals = FinancialGoal::query()
            ->where('user_id', $user->id)
            ->with(['fundingAccounts.financialAccount', 'milestones', 'linkedLiability'])
            ->orderBy('priority')
            ->orderBy('target_date')
            ->get();

        foreach ($goals as $g) {
            $this->debtFreeSync->syncGoal($g);
        }

        return response()->json(['data' => $goals]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'goal_type' => ['required', Rule::enum(GoalType::class)],
            'currency_code' => ['required', 'string', 'size:3', 'exists:currencies,code'],
            'target_amount' => ['required', 'numeric', 'min:0.01'],
            'target_date' => ['nullable', 'date_format:Y-m-d'],
            'priority' => ['sometimes', 'integer', 'min:1', 'max:5'],
            'planned_monthly_contribution' => ['nullable', 'numeric', 'min:0'],
            'linked_liability_id' => [
                'nullable',
                'integer',
                Rule::exists('liabilities', 'id')->where('user_id', $user->id),
            ],
            'emergency_months_target' => ['nullable', 'integer', 'min:1', 'max:36'],
            'icon_key' => ['sometimes', 'string', 'max:64'],
            'color_token' => ['sometimes', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'funding_account_ids' => ['sometimes', 'array'],
            'funding_account_ids.*' => [
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $user->id),
            ],
        ]);

        $goal = $this->managementService->createGoal($user, $validated);

        return response()->json(['data' => $goal], 201);
    }

    public function show(FinancialGoal $goal): JsonResponse
    {
        Gate::authorize('view', $goal);
        $goal->load(['fundingAccounts.financialAccount', 'milestones', 'contributions', 'linkedLiability']);
        $this->debtFreeSync->syncGoal($goal);

        return response()->json(['data' => $goal]);
    }

    public function update(Request $request, FinancialGoal $goal): JsonResponse
    {
        Gate::authorize('update', $goal);

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:140'],
            'target_date' => ['nullable', 'date_format:Y-m-d'],
            'priority' => ['sometimes', 'integer', 'min:1', 'max:5'],
            'planned_monthly_contribution' => ['nullable', 'numeric', 'min:0'],
            'status' => ['sometimes', Rule::enum(GoalStatus::class)],
            'icon_key' => ['sometimes', 'string', 'max:64'],
            'color_token' => ['sometimes', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'funding_account_ids' => ['sometimes', 'array'],
            'funding_account_ids.*' => [
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $user->id),
            ],
        ]);

        $updated = $this->managementService->updateGoal($user, $goal, $validated);

        return response()->json(['data' => $updated]);
    }

    public function destroy(FinancialGoal $goal): JsonResponse
    {
        Gate::authorize('delete', $goal);

        $cancelled = $this->managementService->cancelGoal($goal);

        return response()->json(['data' => $cancelled]);
    }

    public function storeMilestone(Request $request, FinancialGoal $goal): JsonResponse
    {
        Gate::authorize('update', $goal);

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'target_amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        $milestone = $this->milestoneService->createCustomMilestone($user, $goal, $validated);

        return response()->json(['data' => $milestone], 201);
    }

    public function destroyMilestone(FinancialGoal $goal, GoalMilestone $milestone): JsonResponse
    {
        Gate::authorize('update', $goal);
        if ($milestone->financial_goal_id !== $goal->id) {
            abort(404);
        }
        $milestone->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function adjust(Request $request, FinancialGoal $goal): JsonResponse
    {
        Gate::authorize('update', $goal);

        $validated = $request->validate([
            'target_amount' => ['sometimes', 'numeric', 'min:0.01'],
            'target_date' => ['nullable', 'date_format:Y-m-d'],
            'priority' => ['sometimes', 'integer', 'min:1', 'max:5'],
            'planned_monthly_contribution' => ['nullable', 'numeric', 'min:0'],
        ]);

        $adjusted = $this->milestoneService->adjustGoal($goal, $validated);

        return response()->json(['data' => $adjusted]);
    }

    public function projection(Request $request, FinancialGoal $goal): JsonResponse
    {
        Gate::authorize('view', $goal);
        $this->debtFreeSync->syncGoal($goal);

        $validated = $request->validate([
            'simulated_monthly_contribution' => ['nullable', 'numeric', 'min:0'],
        ]);

        $sim = isset($validated['simulated_monthly_contribution'])
            ? (string) $validated['simulated_monthly_contribution']
            : null;

        return response()->json(['data' => $this->projectionService->project($goal, $sim)]);
    }

    public function emergencyReadiness(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'lookback_months' => ['sometimes', 'integer', 'min:1', 'max:24'],
        ]);

        $months = isset($validated['lookback_months']) ? (int) $validated['lookback_months'] : 6;

        return response()->json(['data' => $this->emergencyCalculator->calculateReadiness($user, $months)]);
    }

    public function earmarkAvailability(Request $request, FinancialAccount $account): JsonResponse
    {
        Gate::authorize('view', $account);

        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => [
                'financial_account_id' => $account->id,
                'currency_code' => $account->currency_code,
                'current_balance' => $account->current_balance,
                'earmarked_total' => $this->earmarkService->getAccountEarmarkedTotal($user, $account),
                'available_for_earmark' => $this->earmarkService->getAccountAvailableForEarmark($user, $account),
            ],
        ]);
    }
}
