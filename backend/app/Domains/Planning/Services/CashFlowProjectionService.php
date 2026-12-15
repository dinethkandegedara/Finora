<?php

declare(strict_types=1);

namespace App\Domains\Planning\Services;

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Calendar\Services\CalendarDomainSyncService;
use App\Domains\Identity\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

final class CashFlowProjectionService
{
    public function __construct(
        private readonly CalendarDomainSyncService $calendarSync,
    ) {}

    /**
     * Deterministic Daily, Weekly, or Monthly Cash-Flow Projection fusing liquid accounts
     * with unified scheduled obligations (inflows, expenses, loans, subscriptions, pawns).
     *
     * @param  list<array{date: string, direction: string, amount: string}>  $extraAdjustments
     * @return array<string, mixed>
     */
    public function project(
        User $user,
        string $granularity = 'monthly',
        int $horizonDays = 90,
        array $extraAdjustments = [],
    ): array {
        $daysCount = max(7, min(365, $horizonDays));
        $today = CarbonImmutable::today();
        $dateFrom = $today->format('Y-m-d');
        $dateTo = $today->addDays($daysCount - 1)->format('Y-m-d');

        $profile = $user->financialProfile;
        $baseCurrency = $profile !== null ? $profile->base_currency_code : 'USD';

        // Starting liquid cash balance
        $startingBalance = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $accounts = FinancialAccount::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('is_archived', false)
            ->whereNotIn('account_type', [
                AccountType::CREDIT_CARD->value,
                AccountType::INVESTMENT->value,
                AccountType::FIXED_DEPOSIT->value,
            ])
            ->get();

        foreach ($accounts as $acc) {
            $startingBalance = $startingBalance->plus(BigDecimal::of($acc->current_balance));
        }

        // Gather unposted scheduled events
        $events = $this->calendarSync->getUnifiedEventsForRange($user, $dateFrom, $dateTo);

        /** @var array<string, array{inflows: BigDecimal, outflows: BigDecimal}> $dailyFlows */
        $dailyFlows = [];
        foreach ($events as $ev) {
            if (in_array($ev->status, ['completed', 'skipped', 'cancelled'], true)) {
                continue;
            }
            $this->addFlow($dailyFlows, $ev->dueDate, $ev->direction, $ev->baseExpectedAmount);
        }

        // Apply optional read-only what-if scenario adjustments
        foreach ($extraAdjustments as $adj) {
            if ($adj['date'] >= $dateFrom && $adj['date'] <= $dateTo) {
                $this->addFlow($dailyFlows, $adj['date'], $adj['direction'], $adj['amount']);
            }
        }

        // Compute daily timeline first for exact lowest balance & negative date
        $running = $startingBalance->toScale(4, RoundingMode::HalfUp);
        $lowestBalance = $running;
        $lowestDate = $dateFrom;
        $firstNegativeDate = $running->isNegative() ? $dateFrom : null;

        /** @var list<array{date: string, opening: BigDecimal, inflows: BigDecimal, outflows: BigDecimal, closing: BigDecimal}> $dailyRows */
        $dailyRows = [];
        for ($i = 0; $i < $daysCount; $i++) {
            $d = $today->addDays($i)->format('Y-m-d');
            $in = $dailyFlows[$d]['inflows'] ?? BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            $out = $dailyFlows[$d]['outflows'] ?? BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            $closing = $running->plus($in)->minus($out)->toScale(4, RoundingMode::HalfUp);

            if ($closing->isLessThan($lowestBalance)) {
                $lowestBalance = $closing;
                $lowestDate = $d;
            }
            if ($closing->isNegative() && $firstNegativeDate === null) {
                $firstNegativeDate = $d;
            }

            $dailyRows[] = [
                'date' => $d,
                'opening' => $running,
                'inflows' => $in,
                'outflows' => $out,
                'closing' => $closing,
            ];
            $running = $closing;
        }

        $periods = $this->aggregatePeriods($dailyRows, $granularity);

        return [
            'granularity' => $granularity,
            'horizon_days' => $daysCount,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'base_currency_code' => $baseCurrency,
            'starting_liquid_balance_base' => $startingBalance->toScale(4, RoundingMode::HalfUp)->__toString(),
            'ending_projected_balance_base' => $running->toScale(4, RoundingMode::HalfUp)->__toString(),
            'lowest_projected_balance_base' => $lowestBalance->toScale(4, RoundingMode::HalfUp)->__toString(),
            'lowest_balance_date' => $lowestDate,
            'first_negative_date' => $firstNegativeDate,
            'periods' => $periods,
        ];
    }

    /**
     * @param  array<string, array{inflows: BigDecimal, outflows: BigDecimal}>  $flows
     */
    private function addFlow(array &$flows, string $date, string $direction, string $amount): void
    {
        if (! isset($flows[$date])) {
            $flows[$date] = [
                'inflows' => BigDecimal::zero()->toScale(4, RoundingMode::HalfUp),
                'outflows' => BigDecimal::zero()->toScale(4, RoundingMode::HalfUp),
            ];
        }

        $dec = BigDecimal::of($amount)->toScale(4, RoundingMode::HalfUp);
        if ($direction === 'inflow') {
            $flows[$date]['inflows'] = $flows[$date]['inflows']->plus($dec);
        } elseif ($direction === 'outflow') {
            $flows[$date]['outflows'] = $flows[$date]['outflows']->plus($dec);
        }
    }

    /**
     * @param  list<array{date: string, opening: BigDecimal, inflows: BigDecimal, outflows: BigDecimal, closing: BigDecimal}>  $dailyRows
     * @return list<array<string, mixed>>
     */
    private function aggregatePeriods(array $dailyRows, string $granularity): array
    {
        if ($granularity === 'daily') {
            return array_map(static fn (array $r): array => [
                'period_label' => $r['date'],
                'date_from' => $r['date'],
                'date_to' => $r['date'],
                'opening_base' => $r['opening']->toScale(4, RoundingMode::HalfUp)->__toString(),
                'inflows_base' => $r['inflows']->toScale(4, RoundingMode::HalfUp)->__toString(),
                'outflows_base' => $r['outflows']->toScale(4, RoundingMode::HalfUp)->__toString(),
                'net_flow_base' => $r['inflows']->minus($r['outflows'])->toScale(4, RoundingMode::HalfUp)->__toString(),
                'closing_base' => $r['closing']->toScale(4, RoundingMode::HalfUp)->__toString(),
                'min_balance_base' => $r['closing']->toScale(4, RoundingMode::HalfUp)->__toString(),
                'is_negative' => $r['closing']->isNegative(),
            ], $dailyRows);
        }

        /** @var array<string, array{label: string, from: string, to: string, opening: BigDecimal, inflows: BigDecimal, outflows: BigDecimal, closing: BigDecimal, min: BigDecimal}> $buckets */
        $buckets = [];
        foreach ($dailyRows as $r) {
            $dt = CarbonImmutable::createFromFormat('!Y-m-d', $r['date'], 'UTC');
            $key = $granularity === 'weekly' && $dt !== null
                ? $dt->format('o-\WW')
                : substr($r['date'], 0, 7);

            if (! isset($buckets[$key])) {
                $buckets[$key] = [
                    'label' => $key,
                    'from' => $r['date'],
                    'to' => $r['date'],
                    'opening' => $r['opening'],
                    'inflows' => $r['inflows'],
                    'outflows' => $r['outflows'],
                    'closing' => $r['closing'],
                    'min' => $r['closing'],
                ];
            } else {
                $buckets[$key]['to'] = $r['date'];
                $buckets[$key]['inflows'] = $buckets[$key]['inflows']->plus($r['inflows']);
                $buckets[$key]['outflows'] = $buckets[$key]['outflows']->plus($r['outflows']);
                $buckets[$key]['closing'] = $r['closing'];
                if ($r['closing']->isLessThan($buckets[$key]['min'])) {
                    $buckets[$key]['min'] = $r['closing'];
                }
            }
        }

        return array_values(array_map(static fn (array $b): array => [
            'period_label' => $b['label'],
            'date_from' => $b['from'],
            'date_to' => $b['to'],
            'opening_base' => $b['opening']->toScale(4, RoundingMode::HalfUp)->__toString(),
            'inflows_base' => $b['inflows']->toScale(4, RoundingMode::HalfUp)->__toString(),
            'outflows_base' => $b['outflows']->toScale(4, RoundingMode::HalfUp)->__toString(),
            'net_flow_base' => $b['inflows']->minus($b['outflows'])->toScale(4, RoundingMode::HalfUp)->__toString(),
            'closing_base' => $b['closing']->toScale(4, RoundingMode::HalfUp)->__toString(),
            'min_balance_base' => $b['min']->toScale(4, RoundingMode::HalfUp)->__toString(),
            'is_negative' => $b['min']->isNegative(),
        ], $buckets));
    }
}
