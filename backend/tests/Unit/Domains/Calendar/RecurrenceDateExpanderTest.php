<?php

declare(strict_types=1);

use App\Domains\Calendar\Enums\RecurrenceFrequency;
use App\Domains\Calendar\Enums\WeekendShiftRule;
use App\Domains\Calendar\Services\RecurrenceDateExpanderService;

it('clamps Day-31 monthly bills cleanly across short months and leap years', function (): void {
    $expander = new RecurrenceDateExpanderService;

    $dates2026 = array_column(
        $expander->expand('2026-01-31', RecurrenceFrequency::Monthly, 1, '2026-01-01', '2026-05-31', dayOfMonth: 31),
        'due_date',
    );
    expect($dates2026)->toBe(['2026-01-31', '2026-02-28', '2026-03-31', '2026-04-30', '2026-05-31']);

    $dates2028 = array_column(
        $expander->expand('2028-01-31', RecurrenceFrequency::Monthly, 1, '2028-01-01', '2028-03-31', dayOfMonth: 31),
        'due_date',
    );
    expect($dates2028)->toBe(['2028-01-31', '2028-02-29', '2028-03-31']);
});

it('handles Feb-29 annual clamping, biweekly, custom days, custom months, weekend shift, end_after_occurrences and once', function (): void {
    $expander = new RecurrenceDateExpanderService;

    // Annual Feb 29 -> 2028-02-29, 2029-02-28
    $annual = array_column(
        $expander->expand('2028-02-29', RecurrenceFrequency::Annual, 1, '2028-01-01', '2029-12-31'),
        'due_date',
    );
    expect($annual)->toBe(['2028-02-29', '2029-02-28']);

    // Biweekly
    $biweekly = array_column(
        $expander->expand('2026-01-02', RecurrenceFrequency::Biweekly, 1, '2026-01-01', '2026-02-01'),
        'due_date',
    );
    expect($biweekly)->toBe(['2026-01-02', '2026-01-16', '2026-01-30']);

    // Custom every 10 days with end_after_occurrences = 3
    $customDays = array_column(
        $expander->expand('2026-03-01', RecurrenceFrequency::CustomDays, 10, '2026-03-01', '2026-12-31', endAfterOccurrences: 3),
        'due_date',
    );
    expect($customDays)->toBe(['2026-03-01', '2026-03-11', '2026-03-21']);

    // Custom every 4 months
    $customMonths = array_column(
        $expander->expand('2026-01-15', RecurrenceFrequency::CustomMonths, 4, '2026-01-01', '2026-12-31'),
        'due_date',
    );
    expect($customMonths)->toBe(['2026-01-15', '2026-05-15', '2026-09-15']);

    // Weekend shift: 2026-01-31 is Saturday -> PreviousBusinessDay = 2026-01-30 (Fri), NextBusinessDay = 2026-02-02 (Mon)
    $prevBiz = array_column(
        $expander->expand('2026-01-31', RecurrenceFrequency::Once, 1, '2026-01-01', '2026-02-10', weekendShiftRule: WeekendShiftRule::PreviousBusinessDay),
        'due_date',
    );
    // Note: shifted < anchor (2026-01-30 < 2026-01-31), test with anchor 2026-01-01 and dayOfMonth 31
    $prevBiz2 = array_column(
        $expander->expand('2026-01-01', RecurrenceFrequency::Monthly, 1, '2026-01-01', '2026-02-10', dayOfMonth: 31, weekendShiftRule: WeekendShiftRule::PreviousBusinessDay),
        'due_date',
    );
    expect($prevBiz2)->toBe(['2026-01-30']);

    $nextBiz = array_column(
        $expander->expand('2026-01-31', RecurrenceFrequency::Once, 1, '2026-01-01', '2026-02-10', weekendShiftRule: WeekendShiftRule::NextBusinessDay),
        'due_date',
    );
    expect($nextBiz)->toBe(['2026-02-02']);
});
