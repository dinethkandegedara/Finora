<?php

declare(strict_types=1);

namespace App\Domains\Automation\Http\Controllers;

use App\Domains\Automation\Models\AutomationExecutionLog;
use App\Domains\Automation\Models\AutomationRule;
use App\Domains\Automation\Models\ScheduledReportSubscription;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AutomationRuleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $rules = AutomationRule::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->orderBy('priority')
            ->get();

        return response()->json(['data' => $rules]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'priority' => ['sometimes', 'integer', 'min:1', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
            'conditions_json' => ['required', 'array', 'min:1'],
            'actions_json' => ['required', 'array', 'min:1'],
        ]);

        $rule = AutomationRule::query()->create([
            'user_id' => $user->id,
            'name' => (string) $validated['name'],
            'priority' => (int) ($validated['priority'] ?? 100),
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'conditions_json' => $validated['conditions_json'],
            'actions_json' => $validated['actions_json'],
        ]);

        return response()->json(['data' => $rule], 201);
    }

    public function update(Request $request, AutomationRule $rule): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($rule->user_id !== $user->id) {
            throw new FinoraDomainException(ErrorCode::CROSS_TENANT_FORBIDDEN, 'Rule not found.', 404);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'priority' => ['sometimes', 'integer', 'min:1', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
            'conditions_json' => ['sometimes', 'array', 'min:1'],
            'actions_json' => ['sometimes', 'array', 'min:1'],
        ]);

        $rule->update($validated);

        return response()->json(['data' => $rule]);
    }

    public function destroy(Request $request, AutomationRule $rule): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($rule->user_id !== $user->id) {
            throw new FinoraDomainException(ErrorCode::CROSS_TENANT_FORBIDDEN, 'Rule not found.', 404);
        }

        $rule->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function logs(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $logs = AutomationExecutionLog::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return response()->json(['data' => $logs]);
    }

    public function listSubscriptions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $subs = ScheduledReportSubscription::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $subs]);
    }

    public function storeSubscription(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'report_type' => ['required', 'string', 'max:48'],
            'cadence' => ['required', 'string', 'in:weekly,monthly'],
            'format' => ['required', 'string', 'in:csv,pdf'],
        ]);

        $sub = ScheduledReportSubscription::query()->create([
            'user_id' => $user->id,
            'name' => (string) $validated['name'],
            'report_type' => (string) $validated['report_type'],
            'cadence' => (string) $validated['cadence'],
            'format' => (string) $validated['format'],
            'is_active' => true,
            'next_run_at' => now()->addDays($validated['cadence'] === 'weekly' ? 7 : 30),
        ]);

        return response()->json(['data' => $sub], 201);
    }

    public function destroySubscription(Request $request, ScheduledReportSubscription $subscription): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($subscription->user_id !== $user->id) {
            throw new FinoraDomainException(ErrorCode::CROSS_TENANT_FORBIDDEN, 'Subscription not found.', 404);
        }

        $subscription->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}
