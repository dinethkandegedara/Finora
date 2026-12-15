<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Liabilities\Enums\ScheduleStatus;
use App\Domains\Liabilities\Models\Liability;
use App\Domains\Liabilities\Models\LiabilitySchedule;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('records late fees, calculates pure read-only settlement quote, executes atomic early settlement waiving future schedules, and guards double settlement + tenant isolation', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);
    $other = User::factory()->create();

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '200000.0000',
        'opening_balance_date' => '2026-01-01',
    ]);

    $this->actingAs($user);

    $loanId = (int) $this->postJson('/api/v1/liabilities', [
        'name' => 'Personal Term Loan',
        'liability_type' => 'personal_loan',
        'currency_code' => 'USD',
        'principal_original' => '100000.00',
        'interest_convention' => 'reducing_balance',
        'day_count_basis' => 'act_365',
        'interest_rate' => '12.000000',
        'term_periods' => 12,
        'start_date' => '2026-01-01',
        'is_existing_liability' => true,
    ])->assertCreated()->json('data.id');

    // 1. Record late fee -> increments unpaid_fees & marks first schedule overdue
    $this->postJson("/api/v1/liabilities/{$loanId}/late-fees", [
        'fee_amount' => '250.00',
        'notes' => 'Missed installment 1',
    ])->assertOk()
        ->assertJsonPath('data.unpaid_fees', '250.0000')
        ->assertJsonPath('data.schedules.0.status', ScheduleStatus::OVERDUE->value);

    // 2. Read-only settlement quote on Day 100 (2026-04-11): P=100,000, Int=3,287.67, Fee=250, ETF=100 -> Net=103,637.67
    $quoteRes = $this->getJson("/api/v1/liabilities/{$loanId}/settlement-quote?settlement_date=2026-04-11&early_termination_fee=100.00")
        ->assertOk();
    expect($quoteRes->json('data.accrual_days'))->toBe(100)
        ->and($quoteRes->json('data.accrued_interest_to_date'))->toBe('3287.6700')
        ->and($quoteRes->json('data.net_settlement_amount'))->toBe('103637.6700');

    // Verify quote did NOT mutate liability
    expect(Liability::query()->withoutTenantScope()->findOrFail($loanId)->principal_outstanding)->toBe('100000.0000');

    // 3. Execute atomic early settlement
    $this->postJson("/api/v1/liabilities/{$loanId}/settle", [
        'financial_account_id' => $bank->id,
        'settlement_date' => '2026-04-11',
        'early_termination_fee' => '100.00',
    ])->assertOk()
        ->assertJsonPath('data.status', 'settled_early');

    $settled = Liability::query()->withoutTenantScope()->findOrFail($loanId);
    expect($settled->principal_outstanding)->toBe('0.0000')
        ->and($settled->unpaid_fees)->toBe('0.0000')
        ->and($settled->accrued_interest_unpaid)->toBe('0.0000');

    $waivedCount = LiabilitySchedule::query()
        ->withoutTenantScope()
        ->where('liability_id', $loanId)
        ->where('status', ScheduleStatus::WAIVED->value)
        ->count();
    expect($waivedCount)->toBe(12);

    // 4. Double-settlement rejected with 409
    $this->postJson("/api/v1/liabilities/{$loanId}/settle", [
        'financial_account_id' => $bank->id,
        'settlement_date' => '2026-04-12',
    ])->assertStatus(409);

    // Ledger balanced
    $totals = DB::table('journal_lines')
        ->where('user_id', $user->id)
        ->selectRaw('SUM(debit_base_amount) as d, SUM(credit_base_amount) as c')
        ->first();
    expect((string) $totals->d)->toBe((string) $totals->c);

    // Cross-tenant denial
    $this->actingAs($other);
    $this->getJson("/api/v1/liabilities/{$loanId}/settlement-quote?settlement_date=2026-04-11")->assertNotFound();
    $this->postJson("/api/v1/liabilities/{$loanId}/late-fees", ['fee_amount' => '10'])->assertNotFound();
});
