<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Http\Controllers;

use App\Domains\Calendar\Enums\AutoPostMode;
use App\Domains\Calendar\Enums\RecurrenceFrequency;
use App\Domains\Calendar\Enums\ScheduleDirection;
use App\Domains\Calendar\Enums\ScheduleType;
use App\Domains\Calendar\Enums\WeekendShiftRule;
use App\Domains\Calendar\Models\RecurringSchedule;
use App\Domains\Calendar\Models\ScheduleOccurrence;
use App\Domains\Calendar\Services\RecurringScheduleService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class RecurringScheduleController extends Controller
{
    public function __construct(
        private readonly RecurringScheduleService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $schedules = RecurringSchedule::query()
            ->where('user_id', $user->id)
            ->with(['latestVersion'])
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $schedules]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'schedule_type' => ['required', Rule::enum(ScheduleType::class)],
            'direction' => ['sometimes', Rule::enum(ScheduleDirection::class)],
            'auto_post_mode' => ['sometimes', Rule::enum(AutoPostMode::class)],
            'reminder_days_before' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'effective_from_date' => ['required', 'date_format:Y-m-d'],
            'expected_amount' => ['required', 'numeric', 'min:0'],
            'currency_code' => ['required', 'string', 'size:3', 'exists:currencies,code'],
            'financial_account_id' => [
                'nullable',
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $user->id),
            ],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('user_id', $user->id),
            ],
            'recurrence_frequency' => ['required', Rule::enum(RecurrenceFrequency::class)],
            'interval_count' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'day_of_month' => ['nullable', 'integer', 'min:1', 'max:31'],
            'day_of_week' => ['nullable', 'integer', 'min:0', 'max:6'],
            'end_after_occurrences' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'weekend_shift_rule' => ['sometimes', Rule::enum(WeekendShiftRule::class)],
        ]);

        $schedule = $this->service->createSchedule($user, $validated);

        return response()->json(['data' => $schedule], 201);
    }

    public function show(Request $request, RecurringSchedule $schedule): JsonResponse
    {
        Gate::authorize('view', $schedule);
        $schedule->load(['latestVersion', 'versions', 'occurrences']);

        return response()->json(['data' => $schedule]);
    }

    public function update(Request $request, RecurringSchedule $schedule): JsonResponse
    {
        Gate::authorize('update', $schedule);

        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:160'],
            'effective_from_date' => ['required', 'date_format:Y-m-d'],
            'expected_amount' => ['sometimes', 'numeric', 'min:0'],
            'currency_code' => ['sometimes', 'string', 'size:3', 'exists:currencies,code'],
            'financial_account_id' => [
                'nullable',
                'integer',
                Rule::exists('financial_accounts', 'id')->where('user_id', $user->id),
            ],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('user_id', $user->id),
            ],
            'recurrence_frequency' => ['sometimes', Rule::enum(RecurrenceFrequency::class)],
            'interval_count' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'day_of_month' => ['nullable', 'integer', 'min:1', 'max:31'],
            'day_of_week' => ['nullable', 'integer', 'min:0', 'max:6'],
            'end_after_occurrences' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'weekend_shift_rule' => ['sometimes', Rule::enum(WeekendShiftRule::class)],
            'reminder_days_before' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'auto_post_mode' => ['sometimes', Rule::enum(AutoPostMode::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $updated = $this->service->updateScheduleProspective($user, $schedule, $validated);

        return response()->json(['data' => $updated]);
    }

    public function pause(RecurringSchedule $schedule): JsonResponse
    {
        Gate::authorize('update', $schedule);

        return response()->json(['data' => $this->service->pauseSchedule($schedule)]);
    }

    public function resume(RecurringSchedule $schedule): JsonResponse
    {
        Gate::authorize('update', $schedule);

        return response()->json(['data' => $this->service->resumeSchedule($schedule)]);
    }

    public function cancel(RecurringSchedule $schedule): JsonResponse
    {
        Gate::authorize('delete', $schedule);

        return response()->json(['data' => $this->service->cancelSchedule($schedule)]);
    }

    public function overrideOccurrence(Request $request, ScheduleOccurrence $occurrence): JsonResponse
    {
        Gate::authorize('update', $occurrence);

        $validated = $request->validate([
            'expected_amount' => ['sometimes', 'numeric', 'min:0'],
            'due_date' => ['sometimes', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $this->service->overrideOccurrence($occurrence, $validated);

        return response()->json(['data' => $updated]);
    }
}
