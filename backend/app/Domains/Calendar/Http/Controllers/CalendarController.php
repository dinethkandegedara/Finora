<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Http\Controllers;

use App\Domains\Calendar\Services\CalendarProjectionService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class CalendarController extends Controller
{
    public function __construct(
        private readonly CalendarProjectionService $service,
    ) {}

    public function events(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'types' => ['sometimes', 'array'],
            'types.*' => ['string', 'max:40'],
        ]);

        $this->assertRangeWithinYear((string) $validated['date_from'], (string) $validated['date_to']);

        /** @var list<string> $types */
        $types = isset($validated['types']) && is_array($validated['types'])
            ? array_values(array_map('strval', $validated['types']))
            : [];

        $payload = $this->service->getEventsPayload(
            $user,
            (string) $validated['date_from'],
            (string) $validated['date_to'],
            $types,
        );

        return response()->json(['data' => $payload]);
    }

    public function upcoming(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'days' => ['sometimes', 'integer', 'min:1', 'max:366'],
        ]);

        $days = isset($validated['days']) ? (int) $validated['days'] : 30;

        return response()->json(['data' => $this->service->getUpcomingQueue($user, $days)]);
    }

    public function balanceOverlay(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        $this->assertRangeWithinYear((string) $validated['date_from'], (string) $validated['date_to']);

        $payload = $this->service->getBalanceOverlay(
            $user,
            (string) $validated['date_from'],
            (string) $validated['date_to'],
        );

        return response()->json(['data' => $payload]);
    }

    private function assertRangeWithinYear(string $dateFrom, string $dateTo): void
    {
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $dateFrom, 'UTC');
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $dateTo, 'UTC');

        if ($from !== null && $to !== null && $from->diffInDays($to) > 366) {
            throw ValidationException::withMessages([
                'date_to' => ['Date range cannot exceed 366 days.'],
            ]);
        }
    }
}
