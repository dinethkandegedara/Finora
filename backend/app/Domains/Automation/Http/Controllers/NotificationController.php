<?php

declare(strict_types=1);

namespace App\Domains\Automation\Http\Controllers;

use App\Domains\Automation\Models\FinancialAlert;
use App\Domains\Automation\Models\NotificationPreference;
use App\Domains\Automation\Services\ReminderDispatcherService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(
        private readonly ReminderDispatcherService $reminderDispatcher,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $alerts = FinancialAlert::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->whereNull('dismissed_at')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        $unreadCount = FinancialAlert::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->whereNull('dismissed_at')
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'data' => $alerts,
            'meta' => [
                'unread_count' => $unreadCount,
            ],
        ]);
    }

    public function markRead(Request $request, FinancialAlert $alert): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($alert->user_id !== $user->id) {
            throw new FinoraDomainException(ErrorCode::CROSS_TENANT_FORBIDDEN, 'Notification not found.', 404);
        }

        $alert->update(['read_at' => now()]);

        return response()->json(['data' => $alert]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        FinancialAlert::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['data' => ['marked_all_read' => true]]);
    }

    public function dispatchReminders(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $created = $this->reminderDispatcher->dispatchForUser($user);

        return response()->json(['data' => ['dispatched_count' => $created]]);
    }

    public function getPreferences(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $prefs = NotificationPreference::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->orderBy('alert_type')
            ->get();

        return response()->json(['data' => $prefs]);
    }

    public function upsertPreference(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'alert_type' => ['required', 'string', 'max:48'],
            'in_app_enabled' => ['sometimes', 'boolean'],
            'email_enabled' => ['sometimes', 'boolean'],
            'quiet_hours_start' => ['nullable', 'string', 'max:5'],
            'quiet_hours_end' => ['nullable', 'string', 'max:5'],
        ]);

        $pref = NotificationPreference::query()->withoutTenantScope()->updateOrCreate(
            ['user_id' => $user->id, 'alert_type' => (string) $validated['alert_type']],
            [
                'in_app_enabled' => (bool) ($validated['in_app_enabled'] ?? true),
                'email_enabled' => (bool) ($validated['email_enabled'] ?? false),
                'quiet_hours_start' => $validated['quiet_hours_start'] ?? null,
                'quiet_hours_end' => $validated['quiet_hours_end'] ?? null,
            ],
        );

        return response()->json(['data' => $pref]);
    }
}
