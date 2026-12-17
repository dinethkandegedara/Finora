<?php

declare(strict_types=1);

namespace App\Domains\Reports\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Reports\DTOs\ReportFilterDto;
use App\Domains\Reports\Enums\DateRangePreset;
use Carbon\CarbonImmutable;

class ReportFilterResolver
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function resolve(User $user, array $input = [], ?CarbonImmutable $referenceDate = null): ReportFilterDto
    {
        $user->loadMissing('financialProfile');
        $today = $referenceDate ?? CarbonImmutable::today();
        $fyStartMonth = max(1, min(12, (int) ($user->financialProfile?->financial_year_start_month ?? 1)));
        $baseCurrency = strtoupper((string) ($input['currency_code'] ?? $user->financialProfile?->base_currency_code ?? 'USD'));

        $preset = DateRangePreset::tryFrom((string) ($input['preset'] ?? '')) ?? DateRangePreset::ThisMonth;

        if (! empty($input['date_from']) && ! empty($input['date_to']) && empty($input['preset'])) {
            $preset = DateRangePreset::Custom;
        }

        [$dateFrom, $dateTo] = match ($preset) {
            DateRangePreset::ThisMonth => [$today->startOfMonth(), $today->endOfMonth()],
            DateRangePreset::LastMonth => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            DateRangePreset::ThisQuarter => [$today->startOfQuarter(), $today->endOfQuarter()],
            DateRangePreset::ThisCalendarYear => [$today->startOfYear(), $today->endOfYear()],
            DateRangePreset::ThisFinancialYear => $this->resolveFinancialYearBounds($today, $fyStartMonth, 0),
            DateRangePreset::LastFinancialYear => $this->resolveFinancialYearBounds($today, $fyStartMonth, -1),
            DateRangePreset::Last30Days => [$today->subDays(29), $today],
            DateRangePreset::Last90Days => [$today->subDays(89), $today],
            DateRangePreset::Last12Months => [$today->subMonthsNoOverflow(11)->startOfMonth(), $today->endOfMonth()],
            DateRangePreset::Custom => [
                ! empty($input['date_from']) ? CarbonImmutable::parse((string) $input['date_from']) : $today->startOfMonth(),
                ! empty($input['date_to']) ? CarbonImmutable::parse((string) $input['date_to']) : $today->endOfMonth(),
            ],
        };

        if ($dateFrom->greaterThan($dateTo)) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        return new ReportFilterDto(
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            preset: $preset,
            currencyCode: $baseCurrency,
            accountIds: $this->parseIntList($input['account_ids'] ?? []),
            categoryIds: $this->parseIntList($input['category_ids'] ?? []),
            tagIds: $this->parseIntList($input['tag_ids'] ?? []),
            activityIds: $this->parseIntList($input['activity_ids'] ?? []),
            includeTransfers: filter_var($input['include_transfers'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function resolveFinancialYearBounds(CarbonImmutable $today, int $fyStartMonth, int $yearOffset): array
    {
        $startYear = $today->month >= $fyStartMonth ? $today->year : ($today->year - 1);
        $startYear += $yearOffset;

        $start = CarbonImmutable::create($startYear, $fyStartMonth, 1)->startOfDay();
        $end = $start->addYear()->subDay()->endOfDay();

        return [$start, $end];
    }

    /**
     * @return list<int>
     */
    private function parseIntList(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = array_filter(explode(',', $raw), static fn (string $v): bool => trim($v) !== '');
        }
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(intval(...), $raw), static fn (int $v): bool => $v > 0)));
    }
}
