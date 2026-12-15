<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Http\Controllers;

use App\Domains\Calendar\Models\ScheduleOccurrence;
use App\Domains\Calendar\Services\OccurrenceLifecycleService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ScheduleOccurrenceController extends Controller
{
    public function __construct(
        private readonly OccurrenceLifecycleService $service,
    ) {}

    public function pay(Request $request, ScheduleOccurrence $occurrence): JsonResponse
    {
        Gate::authorize('update', $occurrence);

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'financial_account_id' => [
                'required',
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $user->id),
            ],
            'actual_amount' => ['sometimes', 'numeric', 'min:0.0001'],
            'actual_date' => ['sometimes', 'date_format:Y-m-d'],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('user_id', $user->id),
            ],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $completed = $this->service->pay($user, $occurrence, $validated);
        } catch (ConflictHttpException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'error' => ['code' => 'OCCURRENCE_ALREADY_COMPLETED', 'message' => $e->getMessage()],
            ], 409);
        }

        return response()->json(['data' => $completed]);
    }

    public function match(Request $request, ScheduleOccurrence $occurrence): JsonResponse
    {
        Gate::authorize('update', $occurrence);

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'transaction_id' => [
                'required',
                'integer',
                Rule::exists('transactions', 'id')->where('user_id', $user->id),
            ],
        ]);

        $matched = $this->service->matchExisting($user, $occurrence, (int) $validated['transaction_id']);

        return response()->json(['data' => $matched]);
    }

    public function skip(Request $request, ScheduleOccurrence $occurrence): JsonResponse
    {
        Gate::authorize('update', $occurrence);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $skipped = $this->service->skip($occurrence, isset($validated['reason']) ? (string) $validated['reason'] : null);

        return response()->json(['data' => $skipped]);
    }

    public function snooze(Request $request, ScheduleOccurrence $occurrence): JsonResponse
    {
        Gate::authorize('update', $occurrence);

        $validated = $request->validate([
            'due_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $snoozed = $this->service->snooze(
            $occurrence,
            (string) $validated['due_date'],
            isset($validated['notes']) ? (string) $validated['notes'] : null,
        );

        return response()->json(['data' => $snoozed]);
    }
}
