<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Liabilities\Models\Liability;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('handles existing loan opening balance, new loan cash disbursement, EMI repayment splitting, TV-17 partial waterfall, advance prepayment, void reversal, and cross-tenant isolation', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    $provisioner = app(SystemLedgerProvisioner::class);
    $provisioner->provisionForUser($user);
    $other = User::factory()->create();

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '20000.0000',
        'opening_balance_date' => '2026-01-01',
    ]);

    $this->actingAs($user);

    // 1. Existing pre-Finora liability (DR OpeningBalanceEquity / CR Liability -> Bank MUST stay 20,000!)
    $existingRes = $this->postJson('/api/v1/liabilities', [
        'name' => 'Existing Auto Loan',
        'liability_type' => 'personal_loan',
        'lender_name' => 'City Bank',
        'currency_code' => 'USD',
        'principal_original' => '50000.00',
        'interest_convention' => 'reducing_balance',
        'interest_rate' => '12.000000',
        'term_periods' => 12,
        'start_date' => '2026-01-01',
        'is_existing_liability' => true,
    ])->assertCreated();

    $existingId = (int) $existingRes->json('data.id');
    expect($bank->refresh()->current_balance)->toBe('20000.0000');

    // TV-17: Partial repayment < accrued interest (Late Fee = 500, Accrued Int = 2000, Paid = 1800)
    Liability::query()->withoutTenantScope()->where('id', $existingId)->update([
        'unpaid_fees' => '500.0000',
        'accrued_interest_unpaid' => '2000.0000',
    ]);
    $partialRes = $this->postJson("/api/v1/liabilities/{$existingId}/repayments", [
        'financial_account_id' => $bank->id,
        'payment_date' => '2026-02-01',
        'payment_type' => 'partial',
        'total_paid' => '1800.00',
    ])->assertCreated();

    expect($partialRes->json('data.fee_component'))->toBe('500.0000')
        ->and($partialRes->json('data.interest_component'))->toBe('1300.0000')
        ->and($partialRes->json('data.principal_component'))->toBe('0.0000');

    $existingAfter = Liability::query()->withoutTenantScope()->findOrFail($existingId);
    expect($existingAfter->principal_outstanding)->toBe('50000.0000')
        ->and($existingAfter->accrued_interest_unpaid)->toBe('700.0000')
        ->and($existingAfter->unpaid_fees)->toBe('0.0000');

    // 2. New cash disbursement loan (DR Bank / CR Liability -> Bank increases by 120,000!)
    $disbRes = $this->postJson('/api/v1/liabilities', [
        'name' => 'Fresh Personal Loan',
        'liability_type' => 'personal_loan',
        'lender_name' => 'Prime Credit',
        'currency_code' => 'USD',
        'principal_original' => '120000.00',
        'interest_convention' => 'reducing_balance',
        'interest_rate' => '12.000000',
        'term_periods' => 12,
        'start_date' => '2026-01-01',
        'is_existing_liability' => false,
        'disbursement_account_id' => $bank->id,
    ])->assertCreated();

    $loanId = (int) $disbRes->json('data.id');
    // Bank was 20,000 - 1,800 (partial) + 120,000 (disbursed) = 138,200.0000
    expect($bank->refresh()->current_balance)->toBe('138200.0000');

    // 3. Regular EMI Month 1 repayment (10,661.85 -> Prin 9,461.85, Int 1,200.00)
    $emiRes = $this->postJson("/api/v1/liabilities/{$loanId}/repayments", [
        'financial_account_id' => $bank->id,
        'payment_date' => '2026-02-01',
        'payment_type' => 'regular',
        'total_paid' => '10661.85',
    ])->assertCreated();

    $emiPaymentId = (int) $emiRes->json('data.id');
    expect($emiRes->json('data.principal_component'))->toBe('9461.8500')
        ->and($emiRes->json('data.interest_component'))->toBe('1200.0000')
        ->and($bank->refresh()->current_balance)->toBe('127538.1500');

    // Verify Loan Interest Expense ledger strictly equals 1300 + 1200 = 2500 (Principal NEVER hits Expense!)
    $interestLedger = $provisioner->getSystemAccount($user, SystemLedgerKey::LOAN_INTEREST_EXPENSE);
    $interestBal = (string) DB::table('journal_lines')
        ->where('ledger_account_id', $interestLedger->id)
        ->selectRaw('COALESCE(SUM(debit_base_amount - credit_base_amount), 0) as bal')
        ->value('bal');
    expect($interestBal)->toBe('2500.0000');

    // 4. Advance principal prepayment regenerates future schedule
    $this->postJson("/api/v1/liabilities/{$loanId}/repayments", [
        'financial_account_id' => $bank->id,
        'payment_date' => '2026-02-05',
        'payment_type' => 'advance_principal',
        'total_paid' => '50000.00',
    ])->assertCreated();

    $loanDetail = $this->getJson("/api/v1/liabilities/{$loanId}")->assertOk();
    expect($loanDetail->json('data.principal_outstanding'))->toBe('60538.1500')
        ->and(count($loanDetail->json('data.schedules')))->toBeLessThan(12);

    // 5. Void EMI payment restores principal_outstanding cleanly
    $this->postJson("/api/v1/liabilities/{$loanId}/payments/{$emiPaymentId}/void", [
        'reason' => 'Duplicate entry',
    ])->assertOk()
        ->assertJsonPath('data.principal_outstanding', '70000.0000');

    // Verify entire ledger is balanced (SUM(debit_base) === SUM(credit_base))
    $totals = DB::table('journal_lines')
        ->where('user_id', $user->id)
        ->selectRaw('SUM(debit_base_amount) as d, SUM(credit_base_amount) as c')
        ->first();
    expect($totals)->not->toBeNull()
        ->and((string) $totals->d)->toBe((string) $totals->c);

    // Cross-tenant isolation
    $this->actingAs($other);
    $this->getJson("/api/v1/liabilities/{$loanId}")->assertNotFound();
    $this->postJson("/api/v1/liabilities/{$loanId}/repayments", [
        'financial_account_id' => $bank->id,
        'payment_date' => '2026-03-01',
        'total_paid' => '100.00',
    ])->assertUnprocessable();
});
