<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Services;

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Calendar\DTOs\CalendarEventDto;
use App\Domains\Calendar\Models\ScheduleOccurrence;
use App\Domains\Expenses\Models\Subscription;
use App\Domains\Identity\Models\User;
use App\Domains\Income\Models\ExpectedIncome;
use App\Domains\Ledger\Models\ExchangeRate;
use App\Domains\Liabilities\Models\LiabilitySchedule;
use App\Domains\Liabilities\Models\PawnPledge;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

final class CalendarDomainSyncService
{
    /**
     * Unify manual schedule_occurrences with live upstream domain obligations for [dateFrom, dateTo].
     *
     * @param  array{types?: list<string>}  $filters
     * @return list<CalendarEventDto>
     */
    public function getUnifiedEventsForRange(
        User $user,
        string $dateFrom,
        string $dateTo,
        array $filters = [],
    ): array {
        $profile = $user->financialProfile;
        $baseCurrency = $profile !== null ? $profile->base_currency_code : 'USD';
        $allowedTypes = $filters['types'] ?? [];
        $events = [];

        // 1. Manual schedule_occurrences (exclude duplicates linked to authoritative upstream entities)
        if ($allowedTypes === [] || in_array('schedule_occurrence', $allowedTypes, true)) {
            $occurrences = ScheduleOccurrence::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->whereBetween('due_date', [$dateFrom, $dateTo])
                ->with('schedule')
                ->orderBy('due_date')
                ->get();

            foreach ($occurrences as $occ) {
                $schedule = $occ->schedule;
                if ($schedule === null || $schedule->source_entity_type !== null) {
                    continue;
                }

                $events[] = new CalendarEventDto(
                    eventKey: 'schedule_occurrence:'.$occ->id,
                    sourceType: 'schedule_occurrence',
                    sourceId: $occ->id,
                    title: $schedule->title,
                    dueDate: $occ->due_date,
                    direction: $schedule->direction->value,
                    expectedAmount: $occ->expected_amount,
                    currencyCode: $occ->currency_code,
                    baseExpectedAmount: $this->toBase($occ->expected_amount, $occ->currency_code, $baseCurrency, $occ->due_date),
                    status: $occ->status->value,
                    actionUrl: '/calendar',
                    actualAmount: $occ->actual_amount,
                    actualDate: $occ->actual_date,
                );
            }
        }

        // 2. Active Subscriptions
        if ($allowedTypes === [] || in_array('subscription', $allowedTypes, true)) {
            $subs = Subscription::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->whereBetween('next_billing_date', [$dateFrom, $dateTo])
                ->get();

            foreach ($subs as $sub) {
                $dueDate = $sub->next_billing_date->format('Y-m-d');
                $events[] = new CalendarEventDto(
                    eventKey: 'subscription:'.$sub->id.':'.$dueDate,
                    sourceType: 'subscription',
                    sourceId: $sub->id,
                    title: $sub->name,
                    dueDate: $dueDate,
                    direction: 'outflow',
                    expectedAmount: $sub->amount,
                    currencyCode: $sub->currency_code,
                    baseExpectedAmount: $this->toBase($sub->amount, $sub->currency_code, $baseCurrency, $dueDate),
                    status: $this->deriveDateStatus($dueDate),
                    actionUrl: '/expenses',
                );
            }
        }

        // 3. Loan / Liability Installment Schedules
        if ($allowedTypes === [] || in_array('loan_installment', $allowedTypes, true)) {
            $installments = LiabilitySchedule::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->whereBetween('due_date', [$dateFrom, $dateTo])
                ->with('liability')
                ->get();

            foreach ($installments as $inst) {
                $liability = $inst->liability;
                if ($liability === null) {
                    continue;
                }
                $dueDate = $inst->due_date->format('Y-m-d');
                $status = $inst->status->value === 'paid' ? 'completed' : $this->deriveDateStatus($dueDate);

                $events[] = new CalendarEventDto(
                    eventKey: 'loan_installment:'.$inst->id,
                    sourceType: 'loan_installment',
                    sourceId: $inst->id,
                    title: $liability->name.' (#'.$inst->installment_number.')',
                    dueDate: $dueDate,
                    direction: 'outflow',
                    expectedAmount: $inst->scheduled_total,
                    currencyCode: $liability->currency_code,
                    baseExpectedAmount: $this->toBase($inst->scheduled_total, $liability->currency_code, $baseCurrency, $dueDate),
                    status: $status,
                    actionUrl: '/liabilities/'.$liability->id,
                );
            }
        }

        // 4. Gold Pawn Renewal & Maturity Dates
        if ($allowedTypes === [] || in_array('gold_pawn_maturity', $allowedTypes, true)) {
            $pawns = PawnPledge::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->where('redemption_status', 'active')
                ->with('liability')
                ->get();

            foreach ($pawns as $pawn) {
                $liability = $pawn->liability;
                $matDate = $pawn->maturity_date->format('Y-m-d');

                if ($matDate >= $dateFrom && $matDate <= $dateTo) {
                    $events[] = new CalendarEventDto(
                        eventKey: 'gold_pawn_maturity:'.$pawn->id.':maturity',
                        sourceType: 'gold_pawn_maturity',
                        sourceId: $pawn->id,
                        title: 'Gold Pawn Maturity: '.$pawn->lender_name.' ('.$pawn->ticket_number.')',
                        dueDate: $matDate,
                        direction: 'outflow',
                        expectedAmount: $liability->principal_outstanding,
                        currencyCode: $liability->currency_code,
                        baseExpectedAmount: $this->toBase($liability->principal_outstanding, $liability->currency_code, $baseCurrency, $matDate),
                        status: $this->deriveDateStatus($matDate),
                        actionUrl: '/liabilities',
                    );
                }

                if ($pawn->renewal_due_date !== null) {
                    $renDate = $pawn->renewal_due_date->format('Y-m-d');
                    if ($renDate >= $dateFrom && $renDate <= $dateTo) {
                        $events[] = new CalendarEventDto(
                            eventKey: 'gold_pawn_maturity:'.$pawn->id.':renewal',
                            sourceType: 'gold_pawn_maturity',
                            sourceId: $pawn->id,
                            title: 'Gold Pawn Renewal: '.$pawn->lender_name.' ('.$pawn->ticket_number.')',
                            dueDate: $renDate,
                            direction: 'neutral_reminder',
                            expectedAmount: '0.0000',
                            currencyCode: $liability->currency_code,
                            baseExpectedAmount: '0.0000',
                            status: $this->deriveDateStatus($renDate),
                            actionUrl: '/liabilities',
                        );
                    }
                }
            }
        }

        // 5. Expected Incomes
        if ($allowedTypes === [] || in_array('expected_income', $allowedTypes, true)) {
            $expectedIncomes = ExpectedIncome::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->whereBetween('expected_date', [$dateFrom, $dateTo])
                ->whereIn('status', ['pending', 'partial', 'overdue'])
                ->get();

            foreach ($expectedIncomes as $exp) {
                $dueDate = $exp->expected_date->format('Y-m-d');
                $remaining = BigDecimal::of($exp->expected_net_amount)
                    ->minus(BigDecimal::of($exp->received_net_amount))
                    ->toScale(4, RoundingMode::HalfUp);
                $amt = $remaining->isPositive() ? $remaining->__toString() : $exp->expected_net_amount;

                $events[] = new CalendarEventDto(
                    eventKey: 'expected_income:'.$exp->id,
                    sourceType: 'expected_income',
                    sourceId: $exp->id,
                    title: $exp->title,
                    dueDate: $dueDate,
                    direction: 'inflow',
                    expectedAmount: $amt,
                    currencyCode: $exp->currency_code,
                    baseExpectedAmount: $this->toBase($amt, $exp->currency_code, $baseCurrency, $dueDate),
                    status: $this->deriveDateStatus($dueDate),
                    actionUrl: '/income',
                );
            }
        }

        // 6 & 7. Fixed Deposit Maturities & Credit Card Payment Due Dates
        $needFd = $allowedTypes === [] || in_array('fd_maturity', $allowedTypes, true);
        $needCc = $allowedTypes === [] || in_array('credit_card_due', $allowedTypes, true);

        if ($needFd || $needCc) {
            $accounts = FinancialAccount::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->where('is_archived', false)
                ->whereIn('account_type', [
                    AccountType::FIXED_DEPOSIT->value,
                    AccountType::CREDIT_CARD->value,
                ])
                ->get();

            foreach ($accounts as $acc) {
                $meta = is_array($acc->metadata) ? $acc->metadata : [];

                if ($needFd && $acc->account_type === AccountType::FIXED_DEPOSIT && isset($meta['maturity_date']) && is_string($meta['maturity_date'])) {
                    $matDate = substr($meta['maturity_date'], 0, 10);
                    if ($matDate >= $dateFrom && $matDate <= $dateTo) {
                        $events[] = new CalendarEventDto(
                            eventKey: 'fd_maturity:'.$acc->id.':'.$matDate,
                            sourceType: 'fd_maturity',
                            sourceId: $acc->id,
                            title: 'FD Maturity: '.$acc->name,
                            dueDate: $matDate,
                            direction: 'inflow',
                            expectedAmount: $acc->current_balance,
                            currencyCode: $acc->currency_code,
                            baseExpectedAmount: $this->toBase($acc->current_balance, $acc->currency_code, $baseCurrency, $matDate),
                            status: $this->deriveDateStatus($matDate),
                            actionUrl: '/accounts/'.$acc->id,
                        );
                    }
                }

                if ($needCc && $acc->account_type === AccountType::CREDIT_CARD && isset($meta['payment_due_day']) && is_numeric($meta['payment_due_day'])) {
                    $dueDay = max(1, min(31, (int) $meta['payment_due_day']));
                    $cursor = CarbonImmutable::createFromFormat('!Y-m-d', $dateFrom, 'UTC')?->startOfMonth();
                    $end = CarbonImmutable::createFromFormat('!Y-m-d', $dateTo, 'UTC');

                    while ($cursor !== null && $end !== null && $cursor->lte($end)) {
                        $clampedDay = min($dueDay, $cursor->daysInMonth);
                        $ccDate = $cursor->day($clampedDay)->format('Y-m-d');
                        if ($ccDate >= $dateFrom && $ccDate <= $dateTo) {
                            $bal = BigDecimal::of($acc->current_balance);
                            $dueAmt = $bal->isNegative() ? $bal->abs()->toScale(4, RoundingMode::HalfUp)->__toString() : '0.0000';

                            $events[] = new CalendarEventDto(
                                eventKey: 'credit_card_due:'.$acc->id.':'.$ccDate,
                                sourceType: 'credit_card_due',
                                sourceId: $acc->id,
                                title: 'Credit Card Due: '.$acc->name,
                                dueDate: $ccDate,
                                direction: 'outflow',
                                expectedAmount: $dueAmt,
                                currencyCode: $acc->currency_code,
                                baseExpectedAmount: $this->toBase($dueAmt, $acc->currency_code, $baseCurrency, $ccDate),
                                status: $this->deriveDateStatus($ccDate),
                                actionUrl: '/accounts/'.$acc->id,
                            );
                        }
                        $cursor = $cursor->addMonthNoOverflow();
                    }
                }
            }
        }

        usort($events, static fn (CalendarEventDto $a, CalendarEventDto $b): int => strcmp($a->dueDate, $b->dueDate));

        return $events;
    }

    private function toBase(string $amount, string $currency, string $baseCurrency, string $date): string
    {
        if (strtoupper($currency) === strtoupper($baseCurrency)) {
            return BigDecimal::of($amount)->toScale(4, RoundingMode::HalfUp)->__toString();
        }

        $rateRecord = ExchangeRate::query()
            ->where('base_currency_code', strtoupper($currency))
            ->where('quote_currency_code', strtoupper($baseCurrency))
            ->where('effective_date', '<=', $date)
            ->orderByDesc('effective_date')
            ->first();

        $rate = $rateRecord !== null ? BigDecimal::of($rateRecord->rate) : BigDecimal::one();

        return BigDecimal::of($amount)->multipliedBy($rate)->toScale(4, RoundingMode::HalfUp)->__toString();
    }

    private function deriveDateStatus(string $dueDate): string
    {
        $today = CarbonImmutable::today()->format('Y-m-d');

        return $dueDate < $today ? 'overdue' : ($dueDate === $today ? 'due' : 'upcoming');
    }
}
