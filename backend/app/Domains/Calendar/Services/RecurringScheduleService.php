<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Services;

use App\Domains\Calendar\Enums\AutoPostMode;
use App\Domains\Calendar\Enums\OccurrenceStatus;
use App\Domains\Calendar\Enums\RecurrenceFrequency;
use App\Domains\Calendar\Enums\ScheduleDirection;
use App\Domains\Calendar\Enums\ScheduleStatus;
use App\Domains\Calendar\Enums\ScheduleType;
use App\Domains\Calendar\Enums\WeekendShiftRule;
use App\Domains\Calendar\Models\RecurringSchedule;
use App\Domains\Calendar\Models\RecurringScheduleVersion;
use App\Domains\Calendar\Models\ScheduleOccurrence;
use App\Domains\Identity\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class RecurringScheduleService
{
    public function __construct(
        private readonly RecurrenceDateExpanderService $expander,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createSchedule(User $user, array $data): RecurringSchedule
    {
        return DB::transaction(function () use ($user, $data): RecurringSchedule {
            $effectiveFrom = (string) ($data['effective_from_date'] ?? CarbonImmutable::today()->format('Y-m-d'));
            $expectedAmount = BigDecimal::of((string) ($data['expected_amount'] ?? '0'))
                ->toScale(4, RoundingMode::HalfUp)
                ->__toString();

            $schedule = RecurringSchedule::query()->create([
                'user_id' => $user->id,
                'title' => (string) $data['title'],
                'schedule_type' => ScheduleType::from((string) $data['schedule_type']),
                'direction' => ScheduleDirection::from((string) ($data['direction'] ?? 'outflow')),
                'source_entity_type' => isset($data['source_entity_type']) ? (string) $data['source_entity_type'] : null,
                'source_entity_id' => isset($data['source_entity_id']) ? (int) $data['source_entity_id'] : null,
                'auto_post_mode' => AutoPostMode::from((string) ($data['auto_post_mode'] ?? 'manual_confirm')),
                'reminder_days_before' => (int) ($data['reminder_days_before'] ?? 3),
                'status' => ScheduleStatus::Active,
                'notes' => isset($data['notes']) ? (string) $data['notes'] : null,
            ]);

            $version = RecurringScheduleVersion::query()->create([
                'user_id' => $user->id,
                'recurring_schedule_id' => $schedule->id,
                'version_number' => 1,
                'effective_from_date' => $effectiveFrom,
                'effective_to_date' => null,
                'expected_amount' => $expectedAmount,
                'currency_code' => strtoupper((string) ($data['currency_code'] ?? 'USD')),
                'financial_account_id' => isset($data['financial_account_id']) ? (int) $data['financial_account_id'] : null,
                'category_id' => isset($data['category_id']) ? (int) $data['category_id'] : null,
                'recurrence_frequency' => RecurrenceFrequency::from((string) $data['recurrence_frequency']),
                'interval_count' => max(1, (int) ($data['interval_count'] ?? 1)),
                'day_of_month' => isset($data['day_of_month']) ? (int) $data['day_of_month'] : null,
                'day_of_week' => isset($data['day_of_week']) ? (int) $data['day_of_week'] : null,
                'end_after_occurrences' => isset($data['end_after_occurrences']) ? (int) $data['end_after_occurrences'] : null,
                'end_date' => isset($data['end_date']) ? (string) $data['end_date'] : null,
                'weekend_shift_rule' => WeekendShiftRule::from((string) ($data['weekend_shift_rule'] ?? 'none')),
            ]);

            $windowEnd = CarbonImmutable::createFromFormat('!Y-m-d', $effectiveFrom, 'UTC')
                ?->addMonths(12)
                ->format('Y-m-d') ?? CarbonImmutable::today()->addMonths(12)->format('Y-m-d');

            $this->materializeOccurrences($user, $schedule, $version, $effectiveFrom, $windowEnd, 1);

            return $schedule->fresh(['latestVersion', 'occurrences']) ?? $schedule;
        });
    }

    /**
     * Prospective schedule edit: closes active version, creates Version #(N+1),
     * deletes ONLY unposted upcoming/due occurrences >= effective_from_date,
     * leaving all historical completed/skipped occurrences 100% untouched.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateScheduleProspective(User $user, RecurringSchedule $schedule, array $data): RecurringSchedule
    {
        return DB::transaction(function () use ($user, $schedule, $data): RecurringSchedule {
            $effectiveFrom = (string) ($data['effective_from_date'] ?? CarbonImmutable::today()->format('Y-m-d'));

            // Guard: effective_from_date must not precede any already-completed or skipped occurrence
            $latestImmutableDate = ScheduleOccurrence::query()
                ->where('recurring_schedule_id', $schedule->id)
                ->whereIn('status', [OccurrenceStatus::Completed->value, OccurrenceStatus::Skipped->value])
                ->max('due_date');

            if (is_string($latestImmutableDate) && $effectiveFrom <= $latestImmutableDate) {
                throw ValidationException::withMessages([
                    'effective_from_date' => [
                        "Effective date must be after the latest completed/skipped occurrence ({$latestImmutableDate}).",
                    ],
                ]);
            }

            if (isset($data['title'])) {
                $schedule->title = (string) $data['title'];
            }
            if (isset($data['reminder_days_before'])) {
                $schedule->reminder_days_before = (int) $data['reminder_days_before'];
            }
            if (isset($data['auto_post_mode'])) {
                $schedule->auto_post_mode = AutoPostMode::from((string) $data['auto_post_mode']);
            }
            if (array_key_exists('notes', $data)) {
                $schedule->notes = $data['notes'] !== null ? (string) $data['notes'] : null;
            }
            $schedule->save();

            /** @var RecurringScheduleVersion|null $currentVersion */
            $currentVersion = RecurringScheduleVersion::query()
                ->where('recurring_schedule_id', $schedule->id)
                ->orderByDesc('version_number')
                ->first();

            $prevEndDate = CarbonImmutable::createFromFormat('!Y-m-d', $effectiveFrom, 'UTC')
                ?->subDay()
                ->format('Y-m-d');

            if ($currentVersion !== null) {
                $currentVersion->effective_to_date = $prevEndDate;
                $currentVersion->save();
            }

            $nextVersionNumber = ($currentVersion !== null ? $currentVersion->version_number : 0) + 1;
            $expectedAmount = isset($data['expected_amount'])
                ? BigDecimal::of((string) $data['expected_amount'])->toScale(4, RoundingMode::HalfUp)->__toString()
                : ($currentVersion !== null ? $currentVersion->expected_amount : '0.0000');

            $newVersion = RecurringScheduleVersion::query()->create([
                'user_id' => $user->id,
                'recurring_schedule_id' => $schedule->id,
                'version_number' => $nextVersionNumber,
                'effective_from_date' => $effectiveFrom,
                'effective_to_date' => null,
                'expected_amount' => $expectedAmount,
                'currency_code' => isset($data['currency_code'])
                    ? strtoupper((string) $data['currency_code'])
                    : ($currentVersion !== null ? $currentVersion->currency_code : 'USD'),
                'financial_account_id' => array_key_exists('financial_account_id', $data)
                    ? ($data['financial_account_id'] !== null ? (int) $data['financial_account_id'] : null)
                    : $currentVersion?->financial_account_id,
                'category_id' => array_key_exists('category_id', $data)
                    ? ($data['category_id'] !== null ? (int) $data['category_id'] : null)
                    : $currentVersion?->category_id,
                'recurrence_frequency' => isset($data['recurrence_frequency'])
                    ? RecurrenceFrequency::from((string) $data['recurrence_frequency'])
                    : ($currentVersion !== null ? $currentVersion->recurrence_frequency : RecurrenceFrequency::Monthly),
                'interval_count' => isset($data['interval_count'])
                    ? max(1, (int) $data['interval_count'])
                    : ($currentVersion !== null ? $currentVersion->interval_count : 1),
                'day_of_month' => array_key_exists('day_of_month', $data)
                    ? ($data['day_of_month'] !== null ? (int) $data['day_of_month'] : null)
                    : $currentVersion?->day_of_month,
                'day_of_week' => array_key_exists('day_of_week', $data)
                    ? ($data['day_of_week'] !== null ? (int) $data['day_of_week'] : null)
                    : $currentVersion?->day_of_week,
                'end_after_occurrences' => array_key_exists('end_after_occurrences', $data)
                    ? ($data['end_after_occurrences'] !== null ? (int) $data['end_after_occurrences'] : null)
                    : $currentVersion?->end_after_occurrences,
                'end_date' => array_key_exists('end_date', $data)
                    ? ($data['end_date'] !== null ? (string) $data['end_date'] : null)
                    : $currentVersion?->end_date,
                'weekend_shift_rule' => isset($data['weekend_shift_rule'])
                    ? WeekendShiftRule::from((string) $data['weekend_shift_rule'])
                    : ($currentVersion !== null ? $currentVersion->weekend_shift_rule : WeekendShiftRule::None),
            ]);

            // Delete ONLY unposted upcoming/due occurrences >= effective_from_date
            ScheduleOccurrence::query()
                ->where('recurring_schedule_id', $schedule->id)
                ->where('due_date', '>=', $effectiveFrom)
                ->whereIn('status', [OccurrenceStatus::Upcoming->value, OccurrenceStatus::Due->value])
                ->delete();

            $maxOccNumber = (int) ScheduleOccurrence::query()
                ->where('recurring_schedule_id', $schedule->id)
                ->max('occurrence_number');

            $windowEnd = CarbonImmutable::createFromFormat('!Y-m-d', $effectiveFrom, 'UTC')
                ?->addMonths(12)
                ->format('Y-m-d') ?? CarbonImmutable::today()->addMonths(12)->format('Y-m-d');

            $this->materializeOccurrences($user, $schedule, $newVersion, $effectiveFrom, $windowEnd, $maxOccNumber + 1);

            return $schedule->fresh(['latestVersion', 'versions', 'occurrences']) ?? $schedule;
        });
    }

    /**
     * Edit ONLY a single unposted occurrence without creating a new schedule version.
     *
     * @param  array<string, mixed>  $data
     */
    public function overrideOccurrence(ScheduleOccurrence $occurrence, array $data): ScheduleOccurrence
    {
        if (in_array($occurrence->status, [OccurrenceStatus::Completed, OccurrenceStatus::Skipped], true)) {
            throw new ConflictHttpException('Completed or skipped occurrences cannot be edited.');
        }

        if (isset($data['expected_amount'])) {
            $occurrence->expected_amount = BigDecimal::of((string) $data['expected_amount'])
                ->toScale(4, RoundingMode::HalfUp)
                ->__toString();
        }
        if (isset($data['due_date'])) {
            $occurrence->due_date = (string) $data['due_date'];
        }
        if (array_key_exists('notes', $data)) {
            $occurrence->notes = $data['notes'] !== null ? (string) $data['notes'] : null;
        }
        $occurrence->is_manual_override = true;
        $occurrence->save();

        return $occurrence->fresh() ?? $occurrence;
    }

    public function pauseSchedule(RecurringSchedule $schedule): RecurringSchedule
    {
        $schedule->status = ScheduleStatus::Paused;
        $schedule->save();

        return $schedule->fresh(['latestVersion']) ?? $schedule;
    }

    public function resumeSchedule(RecurringSchedule $schedule): RecurringSchedule
    {
        $schedule->status = ScheduleStatus::Active;
        $schedule->save();

        return $schedule->fresh(['latestVersion']) ?? $schedule;
    }

    public function cancelSchedule(RecurringSchedule $schedule): RecurringSchedule
    {
        return DB::transaction(function () use ($schedule): RecurringSchedule {
            $schedule->status = ScheduleStatus::Cancelled;
            $schedule->save();

            // Cancel ONLY unposted future occurrences; preserve completed/skipped history
            ScheduleOccurrence::query()
                ->where('recurring_schedule_id', $schedule->id)
                ->whereIn('status', [
                    OccurrenceStatus::Upcoming->value,
                    OccurrenceStatus::Due->value,
                    OccurrenceStatus::Overdue->value,
                ])
                ->update(['status' => OccurrenceStatus::Cancelled->value]);

            return $schedule->fresh(['latestVersion', 'occurrences']) ?? $schedule;
        });
    }

    private function materializeOccurrences(
        User $user,
        RecurringSchedule $schedule,
        RecurringScheduleVersion $version,
        string $windowStart,
        string $windowEnd,
        int $startingOccurrenceNumber,
    ): void {
        $expanded = $this->expander->expandVersion($version, $windowStart, $windowEnd, $startingOccurrenceNumber);
        $today = CarbonImmutable::today()->format('Y-m-d');

        foreach ($expanded as $item) {
            $status = $item['due_date'] === $today
                ? OccurrenceStatus::Due
                : ($item['due_date'] < $today ? OccurrenceStatus::Overdue : OccurrenceStatus::Upcoming);

            ScheduleOccurrence::query()->create([
                'user_id' => $user->id,
                'recurring_schedule_id' => $schedule->id,
                'recurring_schedule_version_id' => $version->id,
                'occurrence_number' => $item['occurrence_number'],
                'due_date' => $item['due_date'],
                'expected_amount' => $version->expected_amount,
                'currency_code' => $version->currency_code,
                'status' => $status,
                'is_manual_override' => false,
            ]);
        }
    }
}
