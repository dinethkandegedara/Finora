<?php

declare(strict_types=1);

use App\Domains\Calendar\Enums\OccurrenceStatus;
use App\Domains\Calendar\Enums\RecurrenceFrequency;
use App\Domains\Calendar\Enums\ScheduleDirection;
use App\Domains\Calendar\Enums\ScheduleType;
use App\Domains\Calendar\Enums\WeekendShiftRule;
use App\Domains\Calendar\Models\RecurringSchedule;
use App\Domains\Calendar\Models\RecurringScheduleVersion;
use App\Domains\Calendar\Models\ScheduleOccurrence;
use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('persists all 13 schedule types, links versions and occurrences, and enforces uniqueness and tenant isolation', function (): void {
    $this->seed(CurrencySeeder::class);

    $userA = User::factory()->create();
    $userB = User::factory()->create();

    foreach (ScheduleType::cases() as $type) {
        $schedule = RecurringSchedule::factory()->create([
            'user_id' => $userA->id,
            'title' => 'Schedule '.$type->value,
            'schedule_type' => $type,
            'direction' => $type === ScheduleType::Licensing
                ? ScheduleDirection::NeutralReminder
                : ScheduleDirection::Outflow,
        ]);

        expect($schedule->schedule_type)->toBe($type);
    }

    $rent = RecurringSchedule::factory()->create([
        'user_id' => $userA->id,
        'title' => 'Apartment Rent',
        'schedule_type' => ScheduleType::Rent,
    ]);

    $version = RecurringScheduleVersion::query()->create([
        'user_id' => $userA->id,
        'recurring_schedule_id' => $rent->id,
        'version_number' => 1,
        'effective_from_date' => '2026-01-01',
        'expected_amount' => '45000.0000',
        'currency_code' => 'USD',
        'recurrence_frequency' => RecurrenceFrequency::Monthly,
        'interval_count' => 1,
        'day_of_month' => 1,
        'weekend_shift_rule' => WeekendShiftRule::None,
    ]);

    $occ = ScheduleOccurrence::query()->create([
        'user_id' => $userA->id,
        'recurring_schedule_id' => $rent->id,
        'recurring_schedule_version_id' => $version->id,
        'occurrence_number' => 1,
        'due_date' => '2026-01-01',
        'expected_amount' => '45000.0000',
        'currency_code' => 'USD',
        'status' => OccurrenceStatus::Upcoming,
    ]);

    expect($occ->version?->id)->toBe($version->id);
    expect($userA->can('view', $rent))->toBeTrue();
    expect($userB->can('view', $rent))->toBeFalse();

    // Duplicate (recurring_schedule_id, due_date, occurrence_number) must fail
    expect(fn () => ScheduleOccurrence::query()->create([
        'user_id' => $userA->id,
        'recurring_schedule_id' => $rent->id,
        'recurring_schedule_version_id' => $version->id,
        'occurrence_number' => 1,
        'due_date' => '2026-01-01',
        'expected_amount' => '45000.0000',
        'currency_code' => 'USD',
        'status' => OccurrenceStatus::Upcoming,
    ]))->toThrow(QueryException::class);
});
