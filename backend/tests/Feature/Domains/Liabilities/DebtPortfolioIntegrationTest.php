<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('maintains 0.0000 ledger drift across simultaneous reducing-balance loan, flat-rate vehicle lease early settlement, 22K gold pawn renewal/redemption, and money lent receivable', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'LKR']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Main Bank',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'LKR',
        'opening_balance' => '1000000.0000',
        'opening_balance_date' => '2026-01-01',
    ]);

    $this->actingAs($user);

    $assertBalanced = function () use ($user): void {
        $totals = DB::table('journal_lines')
            ->where('user_id', $user->id)
            ->selectRaw('COALESCE(SUM(debit_base_amount), 0) as d, COALESCE(SUM(credit_base_amount), 0) as c')
            ->first();
        expect((string) $totals->d)->toBe((string) $totals->c);
    };

    // 1. Reducing-balance personal loan + EMI + advance prepayment
    $personalLoanId = (int) $this->postJson('/api/v1/liabilities', [
        'name' => 'Personal Loan',
        'liability_type' => 'personal_loan',
        'currency_code' => 'LKR',
        'principal_original' => '120000.00',
        'interest_convention' => 'reducing_balance',
        'interest_rate' => '12.000000',
        'term_periods' => 12,
        'start_date' => '2026-01-01',
        'is_existing_liability' => false,
        'disbursement_account_id' => $bank->id,
    ])->assertCreated()->json('data.id');
    $assertBalanced();

    $this->postJson("/api/v1/liabilities/{$personalLoanId}/repayments", [
        'financial_account_id' => $bank->id,
        'payment_date' => '2026-02-01',
        'payment_type' => 'regular',
        'total_paid' => '10661.85',
    ])->assertCreated();
    $this->postJson("/api/v1/liabilities/{$personalLoanId}/repayments", [
        'financial_account_id' => $bank->id,
        'payment_date' => '2026-02-10',
        'payment_type' => 'advance_principal',
        'total_paid' => '30000.00',
    ])->assertCreated();
    $assertBalanced();

    // 2. Flat-rate vehicle lease + early settlement
    $leaseId = (int) $this->postJson('/api/v1/liabilities', [
        'name' => 'Vehicle Lease',
        'liability_type' => 'vehicle_lease',
        'currency_code' => 'LKR',
        'principal_original' => '240000.00',
        'interest_convention' => 'flat_rate',
        'interest_rate' => '10.000000',
        'term_periods' => 24,
        'start_date' => '2026-01-01',
        'is_existing_liability' => true,
    ])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/liabilities/{$leaseId}/settle", [
        'financial_account_id' => $bank->id,
        'settlement_date' => '2026-04-01',
        'early_termination_fee' => '2500.00',
    ])->assertOk();
    $assertBalanced();

    // 3. 22K Gold Pawn with partial-principal renewal + full redemption
    $pawnId = (int) $this->postJson('/api/v1/gold-pawns', [
        'lender_name' => 'National Gold Bank',
        'ticket_number' => 'INT-GP-1',
        'currency_code' => 'LKR',
        'principal_amount' => '200000.00',
        'interest_rate' => '18.000000',
        'pawn_date' => '2026-01-01',
        'maturity_date' => '2026-07-01',
        'minimum_interest_days' => 15,
        'is_existing_pawn' => true,
        'items' => [
            ['item_description' => '22K Chain', 'karat_purity' => '22', 'gross_weight_grams' => '18.5', 'stone_deduction_grams' => '0.5'],
        ],
    ])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/gold-pawns/{$pawnId}/renew", [
        'financial_account_id' => $bank->id,
        'renewal_date' => '2026-04-01',
        'new_ticket_number' => 'INT-GP-2',
        'new_maturity_date' => '2026-10-01',
        'principal_reduced' => '50000.00',
        'renewal_fee_paid' => '500.00',
    ])->assertOk();
    $this->postJson("/api/v1/gold-pawns/{$pawnId}/redeem", [
        'financial_account_id' => $bank->id,
        'redemption_date' => '2026-05-01',
    ])->assertOk();
    $assertBalanced();

    // 4. Money lent to a friend with partial repayment
    $recvId = (int) $this->postJson('/api/v1/debt-receivables', [
        'counterparty_name' => 'Friend A',
        'currency_code' => 'LKR',
        'principal_lent' => '30000.00',
        'lent_date' => '2026-01-15',
        'is_existing_receivable' => false,
        'financial_account_id' => $bank->id,
    ])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/debt-receivables/{$recvId}/repayments", [
        'financial_account_id' => $bank->id,
        'payment_date' => '2026-02-15',
        'principal_received' => '12500.00',
    ])->assertOk();
    $assertBalanced();
});
