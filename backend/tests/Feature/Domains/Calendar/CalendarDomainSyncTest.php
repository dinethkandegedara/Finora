<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Calendar\Services\CalendarDomainSyncService;
use App\Domains\Calendar\Services\RecurringScheduleService;
use App\Domains\Categories\Models\Category;
use App\Domains\Expenses\Enums\SubscriptionBillingCycle;
use App\Domains\Expenses\Enums\SubscriptionStatus;
use App\Domains\Expenses\Models\Subscription;
use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('unifies manual schedules, subscriptions, FD maturities and credit card due dates with tenant isolation', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $scheduleService = app(RecurringScheduleService::class);
    $scheduleService->createSchedule($user, [
        'title' => 'Electricity Bill',
        'schedule_type' => 'utility_bill',
        'direction' => 'outflow',
        'effective_from_date' => '2026-12-10',
        'expected_amount' => '150.00',
        'currency_code' => 'USD',
        'recurrence_frequency' => 'once',
    ]);

    $category = Category::factory()->create(['user_id' => $user->id]);
    Subscription::query()->create([
        'user_id' => $user->id,
        'name' => 'Netflix',
        'category_id' => $category->id,
        'billing_cycle' => SubscriptionBillingCycle::MONTHLY,
        'amount' => '15.9900',
        'currency_code' => 'USD',
        'start_date' => '2026-01-15',
        'next_billing_date' => '2026-12-15',
        'cancel_reminder_days' => 3,
        'status' => SubscriptionStatus::ACTIVE,
        'auto_renew' => true,
    ]);

    FinancialAccount::factory()->create([
        'user_id' => $user->id,
        'name' => '1-Year FD',
        'account_type' => AccountType::FIXED_DEPOSIT,
        'currency_code' => 'USD',
        'current_balance' => '5000.0000',
        'metadata' => ['maturity_date' => '2026-12-20'],
    ]);

    FinancialAccount::factory()->create([
        'user_id' => $user->id,
        'name' => 'Visa Platinum',
        'account_type' => AccountType::CREDIT_CARD,
        'currency_code' => 'USD',
        'current_balance' => '-420.0000',
        'metadata' => ['payment_due_day' => 25],
    ]);

    $syncService = app(CalendarDomainSyncService::class);
    $events = $syncService->getUnifiedEventsForRange($user, '2026-12-01', '2026-12-31');

    $types = array_map(static fn ($e) => $e->sourceType, $events);
    expect($types)->toContain('schedule_occurrence', 'subscription', 'fd_maturity', 'credit_card_due');

    // Other user sees zero of user's events
    $otherEvents = $syncService->getUnifiedEventsForRange($otherUser, '2026-12-01', '2026-12-31');
    expect($otherEvents)->toBe([]);
});
