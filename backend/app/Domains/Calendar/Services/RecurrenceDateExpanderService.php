<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Services;

use App\Domains\Calendar\Enums\RecurrenceFrequency;
use App\Domains\Calendar\Enums\WeekendShiftRule;
use App\Domains\Calendar\Models\RecurringScheduleVersion;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

final class RecurrenceDateExpanderService
{
    public const MAX_OCCURRENCES = 1000;

    /**
     * Expand a schedule version into deterministic YYYY-MM-DD due dates within [windowStart, windowEnd].
     *
     * @return list<array{occurrence_number: int, due_date: string}>
     */
    public function expandVersion(
        RecurringScheduleVersion $version,
        string $windowStart,
        string $windowEnd,
        int $startingOccurrenceNumber = 1,
    ): array {
        return $this->expand(
            effectiveFromDate: $version->effective_from_date,
            frequency: $version->recurrence_frequency,
            intervalCount: $version->interval_count,
            windowStart: $windowStart,
            windowEnd: $windowEnd,
            dayOfMonth: $version->day_of_month,
            dayOfWeek: $version->day_of_week,
            weekendShiftRule: $version->weekend_shift_rule,
            effectiveToDate: $version->effective_to_date,
            endDate: $version->end_date,
            endAfterOccurrences: $version->end_after_occurrences,
            startingOccurrenceNumber: $startingOccurrenceNumber,
        );
    }

    /**
     * Pure deterministic date expansion.
     *
     * @return list<array{occurrence_number: int, due_date: string}>
     */
    public function expand(
        string $effectiveFromDate,
        RecurrenceFrequency $frequency,
        int $intervalCount,
        string $windowStart,
        string $windowEnd,
        ?int $dayOfMonth = null,
        ?int $dayOfWeek = null,
        WeekendShiftRule $weekendShiftRule = WeekendShiftRule::None,
        ?string $effectiveToDate = null,
        ?string $endDate = null,
        ?int $endAfterOccurrences = null,
        int $startingOccurrenceNumber = 1,
    ): array {
        $interval = max(1, $intervalCount);
        $anchor = $this->parseDate($effectiveFromDate);
        $winStart = $this->parseDate($windowStart);
        $winEnd = $this->parseDate($windowEnd);

        if ($effectiveToDate !== null) {
            $effTo = $this->parseDate($effectiveToDate);
            if ($effTo->lt($winEnd)) {
                $winEnd = $effTo;
            }
        }

        if ($endDate !== null) {
            $end = $this->parseDate($endDate);
            if ($end->lt($winEnd)) {
                $winEnd = $end;
            }
        }

        if ($winEnd->lt($winStart) || $winEnd->lt($anchor)) {
            return [];
        }

        $targetDay = $dayOfMonth ?? $anchor->day;
        $results = [];
        $step = 0;
        $generatedCount = 0;
        $occNumber = max(1, $startingOccurrenceNumber);

        while ($step < self::MAX_OCCURRENCES) {
            $candidate = $this->computeCandidateDate($anchor, $frequency, $interval, $step, $targetDay, $dayOfWeek);

            if ($candidate->gt($winEnd)) {
                break;
            }

            $shifted = $this->applyWeekendShift($candidate, $weekendShiftRule);

            if ($shifted->gte($anchor) && $shifted->gte($winStart) && $shifted->lte($winEnd)) {
                $results[] = [
                    'occurrence_number' => $occNumber,
                    'due_date' => $shifted->format('Y-m-d'),
                ];
            }

            $generatedCount++;
            $occNumber++;
            $step++;

            if ($frequency === RecurrenceFrequency::Once) {
                break;
            }

            if ($endAfterOccurrences !== null && $generatedCount >= $endAfterOccurrences) {
                break;
            }
        }

        return $results;
    }

    private function computeCandidateDate(
        CarbonImmutable $anchor,
        RecurrenceFrequency $frequency,
        int $interval,
        int $step,
        int $targetDay,
        ?int $dayOfWeek,
    ): CarbonImmutable {
        return match ($frequency) {
            RecurrenceFrequency::Once => $anchor,
            RecurrenceFrequency::Daily => $anchor->addDays($step * $interval),
            RecurrenceFrequency::CustomDays => $anchor->addDays($step * $interval),
            RecurrenceFrequency::Weekly => $this->weeklyCandidate($anchor, $step * 7 * $interval, $dayOfWeek),
            RecurrenceFrequency::Biweekly => $this->weeklyCandidate($anchor, $step * 14 * $interval, $dayOfWeek),
            RecurrenceFrequency::Monthly => $this->addMonthsClamped($anchor, $step * $interval, $targetDay),
            RecurrenceFrequency::Quarterly => $this->addMonthsClamped($anchor, $step * 3 * $interval, $targetDay),
            RecurrenceFrequency::SemiAnnual => $this->addMonthsClamped($anchor, $step * 6 * $interval, $targetDay),
            RecurrenceFrequency::Annual => $this->addMonthsClamped($anchor, $step * 12 * $interval, $targetDay),
            RecurrenceFrequency::CustomMonths => $this->addMonthsClamped($anchor, $step * $interval, $targetDay),
        };
    }

    private function weeklyCandidate(CarbonImmutable $anchor, int $daysOffset, ?int $dayOfWeek): CarbonImmutable
    {
        $base = $anchor;
        if ($dayOfWeek !== null && $dayOfWeek >= 0 && $dayOfWeek <= 6 && $base->dayOfWeek !== $dayOfWeek) {
            $diff = ($dayOfWeek - $base->dayOfWeek + 7) % 7;
            $base = $base->addDays($diff);
        }

        return $base->addDays($daysOffset);
    }

    private function addMonthsClamped(CarbonImmutable $anchor, int $monthsToAdd, int $targetDay): CarbonImmutable
    {
        $firstOfTargetMonth = $anchor->startOfMonth()->addMonthsNoOverflow($monthsToAdd);
        $clampedDay = min(max(1, $targetDay), $firstOfTargetMonth->daysInMonth);

        return $firstOfTargetMonth->day($clampedDay);
    }

    private function applyWeekendShift(CarbonImmutable $date, WeekendShiftRule $rule): CarbonImmutable
    {
        if ($rule === WeekendShiftRule::None || ! $date->isWeekend()) {
            return $date;
        }

        if ($rule === WeekendShiftRule::PreviousBusinessDay) {
            return $date->isSaturday() ? $date->subDay() : $date->subDays(2);
        }

        return $date->isSaturday() ? $date->addDays(2) : $date->addDay();
    }

    private function parseDate(string $value): CarbonImmutable
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10), 'UTC');
        if ($date === null) {
            throw new InvalidArgumentException("Invalid calendar date format: {$value}");
        }

        return $date;
    }
}
