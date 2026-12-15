<?php

declare(strict_types=1);

namespace App\Domains\Goals\Http\Controllers;

use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Goals\Models\GoalContribution;
use App\Domains\Goals\Services\GoalContributionService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class GoalContributionController extends Controller
{
    public function __construct(
        private readonly GoalContributionService $service,
    ) {}

    public function index(FinancialGoal $goal): JsonResponse
    {
        Gate::authorize('view', $goal);

        $contributions = GoalContribution::query()
            ->where('financial_goal_id', $goal->id)
            ->with(['financialAccount'])
            ->orderByDesc('contribution_date')
            ->orderByDesc('id')
            ->paginate(25);

        return response()->json(['data' => $contributions]);
    }

    public function store(Request $request, FinancialGoal $goal): JsonResponse
    {
        Gate::authorize('update', $goal);

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'contribution_type' => ['sometimes', Rule::in(['earmark', 'transfer_contribution'])],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'contribution_date' => ['sometimes', 'date_format:Y-m-d'],
            'financial_account_id' => [
                'required_unless:contribution_type,transfer_contribution',
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $user->id),
            ],
            'source_account_id' => [
                'required_if:contribution_type,transfer_contribution',
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $user->id),
            ],
            'destination_account_id' => [
                'required_if:contribution_type,transfer_contribution',
                'integer',
                'different:source_account_id',
                Rule::exists('financial_accounts', 'id')->where('user_id', $user->id),
            ],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $contribution = $this->service->contribute($user, $goal, $validated);

        return response()->json(['data' => $contribution], 201);
    }

    public function withdraw(Request $request, FinancialGoal $goal): JsonResponse
    {
        Gate::authorize('update', $goal);

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'financial_account_id' => [
                'required',
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $user->id),
            ],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'contribution_date' => ['sometimes', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $release = $this->service->withdraw($user, $goal, $validated);

        return response()->json(['data' => $release], 201);
    }
}
