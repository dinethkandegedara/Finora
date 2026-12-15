<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Services;

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Identity\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

final class CalendarProjectionService
{
    public function __construct(
        private readonly CalendarDomainSyncService $syncService,
    ) {}

    /**
     * @param  list<string>  $types
     * @return array<string, mixed>
     */
    public function getEventsPayload(User $user, string $dateFrom, string $dateTo, array $types = []): array
    {
        $events = $this->syncService->getUnifiedEventsForRange($user, $dateFrom, $dateTo, ['types' => $types]);

        $inflows = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $outflows = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $overdueCount = 0;

        foreach ($events as $event) {
            if ($event->status === 'overdue') {
                $overdueCount++;
            }
            if ($event->status === 'cancelled' || $event->status === 'skipped') {
                continue;
            }
            if ($event->direction === 'inflow') {
                $inflows = $inflows->plus(BigDecimal::of($event->baseExpectedAmount));
            } elseif ($event->direction === 'outflow') {
                $outflows = $outflows->plus(BigDecimal::of($event->baseExpectedAmount));
            }
        }

        $net = $inflows->minus($outflows)->toScale(4, RoundingMode::HalfUp);
        $profile = $user->financialProfile;
        $baseCurrency = $profile !== null ? $profile->base_currency_code : 'USD';

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'base_currency_code' => $baseCurrency,
            'total_expected_inflows_base' => $inflows->toScale(4, RoundingMode::HalfUp)->__toString(),
            'total_expected_outflows_base' => $outflows->toScale(4, RoundingMode::HalfUp)->__toString(),
            'net_scheduled_flow_base' => $net->__toString(),
            'overdue_count' => $overdueCount,
            'events' => array_map(static fn ($e): array => $e->toArray(), $events),
        ];
    }

    /**
     * Action Queue: overdue items (past 90 days) + upcoming items in next N days, overdue sorted first.
     *
     * @return array<string, mixed>
     */
    public function getUpcomingQueue(User $user, int $days = 30): array
    {
        $today = CarbonImmutable::today();
        $from = $today->subDays(90)->format('Y-m-d');
        $to = $today->addDays(max(1, min(366, $days)))->format('Y-m-d');

        $events = $this->syncService->getUnifiedEventsForRange($user, $from, $to);

        $overdue = [];
        $upcoming = [];

        foreach ($events as $event) {
            if (in_array($event->status, ['completed', 'skipped', 'cancelled'], true)) {
                continue;
            }

            if ($event->status === 'overdue' || $event->dueDate < $today->format('Y-m-d')) {
                $overdue[] = $event->toArray();
            } else {
                $upcoming[] = $event->toArray();
            }
        }

        return [
            'days' => $days,
            'overdue_count' => count($overdue),
            'upcoming_count' => count($upcoming),
            'overdue' => $overdue,
            'upcoming' => $upcoming,
        ];
    }

    /**
     * Short-term daily projected liquid balance overlay across [dateFrom, dateTo].
     * Already-completed or skipped occurrences are excluded so paid bills are never subtracted twice.
     *
     * @return array<string, mixed>
     */
    public function getBalanceOverlay(User $user, string $dateFrom, string $dateTo): array
    {
        $profile = $user->financialProfile;
        $baseCurrency = $profile !== null ? $profile->base_currency_code : 'USD';

        // Starting liquid cash balance (positive cash/bank/savings/wallet accounts)
        $liquidBalance = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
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
            $liquidBalance = $liquidBalance->plus(BigDecimal::of($acc->current_balance));
        }

        $events = $this->syncService->getUnifiedEventsForRange($user, $dateFrom, $dateTo);

        /** @var array<string, array{inflows: BigDecimal, outflows: BigDecimal}> $byDate */
        $byDate = [];
        foreach ($events as $event) {
            if (in_array($event->status, ['completed', 'skipped', 'cancelled'], true)) {
                continue;
            }

            if (! isset($byDate[$event->dueDate])) {
                $byDate[$event->dueDate] = [
                    'inflows' => BigDecimal::zero()->toScale(4, RoundingMode::HalfUp),
                    'outflows' => BigDecimal::zero()->toScale(4, RoundingMode::HalfUp),
                ];
            }

            if ($event->direction === 'inflow') {
                $byDate[$event->dueDate]['inflows'] = $byDate[$event->dueDate]['inflows']
                    ->plus(BigDecimal::of($event->baseExpectedAmount));
            } elseif ($event->direction === 'outflow') {
                $byDate[$event->dueDate]['outflows'] = $byDate[$event->dueDate]['outflows']
                    ->plus(BigDecimal::of($event->baseExpectedAmount));
            }
        }

        $cursor = CarbonImmutable::createFromFormat('!Y-m-d', $dateFrom, 'UTC');
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $dateTo, 'UTC');
        $running = $liquidBalance->toScale(4, RoundingMode::HalfUp);
        $days = [];
        $firstNegativeDate = null;

        while ($cursor !== null && $end !== null && $cursor->lte($end)) {
            $d = $cursor->format('Y-m-d');
            $dayIn = $byDate[$d]['inflows'] ?? BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            $dayOut = $byDate[$d]['outflows'] ?? BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            $closing = $running->plus($dayIn)->minus($dayOut)->toScale(4, RoundingMode::HalfUp);
            $isNegative = $closing->isNegative();

            if ($isNegative && $firstNegativeDate === null) {
                $firstNegativeDate = $d;
            }

            $days[] = [
                'date' => $d,
                'opening_base' => $running->__toString(),
                'scheduled_inflows_base' => $dayIn->toScale(4, RoundingMode::HalfUp)->__toString(),
                'scheduled_outflows_base' => $dayOut->toScale(4, RoundingMode::HalfUp)->__toString(),
                'projected_closing_base' => $closing->__toString(),
                'is_negative_balance' => $isNegative,
            ];

            $running = $closing;
            $cursor = $cursor->addDay();
        }

        return [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'base_currency_code' => $baseCurrency,
            'starting_liquid_balance_base' => $liquidBalance->toScale(4, RoundingMode::HalfUp)->__toString(),
            'first_negative_date' => $firstNegativeDate,
            'days' => $days,
        ];
    }
}
