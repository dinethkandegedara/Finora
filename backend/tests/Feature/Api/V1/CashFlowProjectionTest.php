<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Calendar\Services\RecurringScheduleService;
use App\Domains\Identity\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('projects daily, weekly, and monthly cash flow accurately and flags lowest balance date', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    FinancialAccount::factory()->create([
        'user_id' => $user->id,
        'account_type' => AccountType::BANK,
        'currency_code' => 'USD',
        'current_balance' => '2000.0000',
    ]);

    $inThreeDays = CarbonImmutable::today()->addDays(3)->format('Y-m-d');
    app(RecurringScheduleService::class)->createSchedule($user, [
        'title' => 'Quarterly Tax',
        'schedule_type' => 'tax',
        'direction' => 'outflow',
        'effective_from_date' => $inThreeDays,
        'expected_amount' => '2500.00',
        'currency_code' => 'USD',
        'recurrence_frequency' => 'once',
    ]);

    $this->actingAs($user)
        ->getJson('/api/v1/planning/cash-flow?granularity=daily&horizon_days=14')
        ->assertOk()
        ->assertJsonPath('data.starting_liquid_balance_base', '2000.0000')
        ->assertJsonPath('data.lowest_projected_balance_base', '-500.0000')
        ->assertJsonPath('data.first_negative_date', $inThreeDays);

    $this->actingAs($user)
        ->getJson('/api/v1/planning/cash-flow?granularity=weekly&horizon_days=30')
        ->assertOk()
        ->assertJsonPath('data.granularity', 'weekly');

    $this->actingAs($user)
        ->getJson('/api/v1/planning/cash-flow?granularity=monthly&horizon_days=90')
        ->assertOk()
        ->assertJsonPath('data.granularity', 'monthly');
});
