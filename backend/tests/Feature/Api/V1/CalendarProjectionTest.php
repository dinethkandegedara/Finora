<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Calendar\Enums\OccurrenceStatus;
use App\Domains\Calendar\Models\ScheduleOccurrence;
use App\Domains\Calendar\Services\RecurringScheduleService;
use App\Domains\Identity\Models\User;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns unified calendar events, upcoming queue, and daily balance overlay excluding completed bills and flagging negative days', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    FinancialAccount::factory()->create([
        'user_id' => $user->id,
        'account_type' => AccountType::BANK,
        'currency_code' => 'USD',
        'current_balance' => '1000.0000',
    ]);

    $service = app(RecurringScheduleService::class);

    // Completed bill on Dec 2 (must NOT be subtracted again from balance overlay)
    $paidSchedule = $service->createSchedule($user, [
        'title' => 'Already Paid Bill',
        'schedule_type' => 'utility_bill',
        'direction' => 'outflow',
        'effective_from_date' => '2026-12-02',
        'expected_amount' => '300.00',
        'currency_code' => 'USD',
        'recurrence_frequency' => 'once',
    ]);
    ScheduleOccurrence::query()
        ->where('recurring_schedule_id', $paidSchedule->id)
        ->update(['status' => OccurrenceStatus::Completed->value]);

    // Unpaid large rent on Dec 5 (1000 - 1500 = -500 -> negative!)
    $service->createSchedule($user, [
        'title' => 'Large Rent',
        'schedule_type' => 'rent',
        'direction' => 'outflow',
        'effective_from_date' => '2026-12-05',
        'expected_amount' => '1500.00',
        'currency_code' => 'USD',
        'recurrence_frequency' => 'once',
    ]);

    $this->actingAs($user)
        ->getJson('/api/v1/calendar/events?date_from=2026-12-01&date_to=2026-12-10')
        ->assertOk()
        ->assertJsonPath('data.total_expected_outflows_base', '1800.0000');

    $this->actingAs($user)
        ->getJson('/api/v1/calendar/upcoming?days=30')
        ->assertOk()
        ->assertJsonStructure(['data' => ['overdue', 'upcoming', 'overdue_count', 'upcoming_count']]);

    $overlayRes = $this->actingAs($user)
        ->getJson('/api/v1/calendar/balance-overlay?date_from=2026-12-01&date_to=2026-12-06')
        ->assertOk()
        ->assertJsonPath('data.starting_liquid_balance_base', '1000.0000')
        ->assertJsonPath('data.first_negative_date', '2026-12-05');

    $days = collect($overlayRes->json('data.days'));
    $dec2 = $days->firstWhere('date', '2026-12-02');
    $dec5 = $days->firstWhere('date', '2026-12-05');

    // Dec 2 paid bill not subtracted twice
    expect($dec2['projected_closing_base'])->toBe('1000.0000');
    // Dec 5 unpaid rent drops balance to -500.0000
    expect($dec5['projected_closing_base'])->toBe('-500.0000');
    expect($dec5['is_negative_balance'])->toBeTrue();
});
