<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Calendar\Enums\OccurrenceStatus;
use App\Domains\Calendar\Models\ScheduleOccurrence;
use App\Domains\Calendar\Services\RecurringScheduleService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Category;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\DTOs\CreateTransactionDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\TransactionPostingService;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('handles pay with variance, double-pay 409, match existing without double-post, skip, snooze and overdue command', function (): void {
    $this->seed(CurrencySeeder::class);

    $user = User::factory()->create();
    $account = FinancialAccount::factory()->create([
        'user_id' => $user->id,
        'account_type' => AccountType::BANK,
        'currency_code' => 'USD',
        'current_balance' => '20000.0000',
    ]);
    $category = Category::factory()->create([
        'user_id' => $user->id,
        'domain_type' => CategoryDomainType::EXPENSE,
    ]);

    $schedule = app(RecurringScheduleService::class)->createSchedule($user, [
        'title' => 'Electricity Bill',
        'schedule_type' => 'utility_bill',
        'direction' => 'outflow',
        'effective_from_date' => '2026-12-01',
        'expected_amount' => '6000.00',
        'currency_code' => 'USD',
        'financial_account_id' => $account->id,
        'category_id' => $category->id,
        'recurrence_frequency' => 'monthly',
        'day_of_month' => 1,
    ]);

    $occurrences = ScheduleOccurrence::query()
        ->where('recurring_schedule_id', $schedule->id)
        ->orderBy('due_date')
        ->get();

    // 1. Pay occurrence #0 with actual 6420.00 vs expected 6000.00
    $occ0 = $occurrences[0];
    $this->actingAs($user)
        ->withHeader('Idempotency-Key', 'pay-occ-0')
        ->postJson("/api/v1/schedule-occurrences/{$occ0->id}/pay", [
            'financial_account_id' => $account->id,
            'actual_amount' => '6420.00',
            'actual_date' => '2026-12-02',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.expected_amount', '6000.0000')
        ->assertJsonPath('data.actual_amount', '6420.0000');

    // Double-pay returns 409
    $this->actingAs($user)
        ->withHeader('Idempotency-Key', 'pay-occ-0-dup')
        ->postJson("/api/v1/schedule-occurrences/{$occ0->id}/pay", [
            'financial_account_id' => $account->id,
        ])
        ->assertStatus(409);

    // 2. Match existing transaction on occ1 without creating a duplicate transaction
    $existingTx = app(TransactionPostingService::class)->create($user, new CreateTransactionDto(
        transactionType: TransactionType::EXPENSE,
        financialAccountId: $account->id,
        transactionDate: '2027-01-01',
        amount: '5900.0000',
        description: 'Imported utility debit',
        categoryId: $category->id,
    ));
    $txCountBefore = Transaction::query()->where('user_id', $user->id)->count();

    $occ1 = $occurrences[1];
    $this->actingAs($user)
        ->postJson("/api/v1/schedule-occurrences/{$occ1->id}/match", [
            'transaction_id' => $existingTx->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.linked_transaction_id', $existingTx->id);

    expect(Transaction::query()->where('user_id', $user->id)->count())->toBe($txCountBefore);

    // 3. Skip occ2 & Snooze occ3
    $occ2 = $occurrences[2];
    $this->actingAs($user)
        ->postJson("/api/v1/schedule-occurrences/{$occ2->id}/skip", ['reason' => 'On vacation'])
        ->assertOk()
        ->assertJsonPath('data.status', 'skipped');

    $occ3 = $occurrences[3];
    $this->actingAs($user)
        ->postJson("/api/v1/schedule-occurrences/{$occ3->id}/snooze", ['due_date' => '2027-03-10'])
        ->assertOk()
        ->assertJsonPath('data.due_date', '2027-03-10')
        ->assertJsonPath('data.is_manual_override', true);

    // 4. Overdue command transitions past due dates
    $this->artisan('finora:mark-overdue-occurrences', ['--date' => '2027-03-15'])
        ->assertExitCode(0);

    expect($occ3->fresh()?->status)->toBe(OccurrenceStatus::Overdue);
});
