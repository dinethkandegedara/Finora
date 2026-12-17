<?php

declare(strict_types=1);

namespace App\Domains\Reports\Services;

use App\Domains\Activities\Models\IncomeActivity;
use App\Domains\Calendar\Models\RecurringSchedule;
use App\Domains\Identity\Models\User;
use App\Domains\Reports\DTOs\ReportFilterDto;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

class ComparativeAnalyticsService
{
    /**
     * @return array<string, mixed>
     */
    public function comparativeTrends(User $user, ReportFilterDto $filter): array
    {
        $endMonth = $filter->dateTo->startOfMonth();
        $startMonth = $endMonth->subMonthsNoOverflow(11);

        $txns = Transaction::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('status', TransactionStatus::POSTED->value)
            ->whereIn('transaction_type', [TransactionType::INCOME->value, TransactionType::EXPENSE->value])
            ->whereDate('transaction_date', '>=', $startMonth->format('Y-m-d'))
            ->whereDate('transaction_date', '<=', $endMonth->endOfMonth()->format('Y-m-d'))
            ->get();

        /** @var array<string, array{income: BigDecimal, expenses: BigDecimal}> $buckets */
        $buckets = [];
        for ($i = 0; $i < 12; $i++) {
            $ym = $startMonth->addMonthsNoOverflow($i)->format('Y-m');
            $buckets[$ym] = ['income' => BigDecimal::zero(), 'expenses' => BigDecimal::zero()];
        }

        foreach ($txns as $tx) {
            $ym = CarbonImmutable::parse($tx->transaction_date)->format('Y-m');
            if (! isset($buckets[$ym])) {
                continue;
            }
            $amt = BigDecimal::of((string) ($tx->base_currency_amount ?: $tx->amount));
            if ($tx->transaction_type === TransactionType::INCOME) {
                $buckets[$ym]['income'] = $buckets[$ym]['income']->plus($amt);
            } else {
                $buckets[$ym]['expenses'] = $buckets[$ym]['expenses']->plus($amt);
            }
        }

        $series = [];
        foreach ($buckets as $ym => $b) {
            $series[] = [
                'month' => $ym,
                'income' => $b['income']->toScale(2, RoundingMode::HalfUp)->__toString(),
                'expenses' => $b['expenses']->toScale(2, RoundingMode::HalfUp)->__toString(),
                'net' => $b['income']->minus($b['expenses'])->toScale(2, RoundingMode::HalfUp)->__toString(),
            ];
        }

        $curr = $buckets[$endMonth->format('Y-m')];
        $prev = $buckets[$endMonth->subMonthNoOverflow()->format('Y-m')];

        return [
            'meta' => $filter->toMetaArray(),
            'monthly_series' => $series,
            'mom' => [
                'current_month' => $endMonth->format('Y-m'),
                'previous_month' => $endMonth->subMonthNoOverflow()->format('Y-m'),
                'income_delta' => $curr['income']->minus($prev['income'])->toScale(2, RoundingMode::HalfUp)->__toString(),
                'expense_delta' => $curr['expenses']->minus($prev['expenses'])->toScale(2, RoundingMode::HalfUp)->__toString(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function recurringObligations(User $user, ReportFilterDto $filter): array
    {
        $schedules = RecurringSchedule::query()
            ->withoutTenantScope()
            ->with('versions')
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->get();

        $totalMonthlyOutflow = BigDecimal::zero();
        $rows = [];

        foreach ($schedules as $s) {
            $latest = $s->versions->sortByDesc('version_number')->first();
            $amount = $latest !== null ? BigDecimal::of((string) $latest->expected_amount) : BigDecimal::zero();
            if ($s->direction->value === 'outflow') {
                $totalMonthlyOutflow = $totalMonthlyOutflow->plus($amount);
            }
            $rows[] = [
                'id' => $s->id,
                'title' => $s->title,
                'schedule_type' => $s->schedule_type->value,
                'direction' => $s->direction->value,
                'expected_amount' => $amount->toScale(2, RoundingMode::HalfUp)->__toString(),
                'recurrence_frequency' => $latest?->recurrence_frequency?->value ?? 'monthly',
            ];
        }

        return [
            'meta' => $filter->toMetaArray(),
            'total_recurring_outflow' => $totalMonthlyOutflow->toScale(2, RoundingMode::HalfUp)->__toString(),
            'obligations' => $rows,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function activityProfitability(User $user, ReportFilterDto $filter): array
    {
        $activities = IncomeActivity::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->get();

        return [
            'meta' => $filter->toMetaArray(),
            'activities' => $activities->map(static fn (IncomeActivity $a): array => [
                'id' => $a->id,
                'name' => $a->name,
                'activity_type' => $a->activity_type->value,
                'status' => $a->status->value,
                'currency_code' => $a->currency_code,
            ])->values()->all(),
        ];
    }
}
