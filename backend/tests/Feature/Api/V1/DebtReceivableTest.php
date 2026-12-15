<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Enums\LedgerAccountType;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('handles TV-21 money lent disbursement with zero expense, partial and interest-bearing repayments, bad-debt write-off, guards, and tenant isolation', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'LKR']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);
    $other = User::factory()->create();

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Bank',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'LKR',
        'opening_balance' => '100000.0000',
        'opening_balance_date' => '2026-01-01',
    ]);

    $this->actingAs($user);

    // 1. TV-21: Lend 30,000 LKR (0% informal) -> Bank drops to 70,000, Expense MUST remain 0.0000
    $recvId = (int) $this->postJson('/api/v1/debt-receivables', [
        'counterparty_name' => 'Kasun Perera',
        'currency_code' => 'LKR',
        'principal_lent' => '30000.00',
        'lent_date' => '2026-01-05',
        'is_existing_receivable' => false,
        'financial_account_id' => $bank->id,
    ])->assertCreated()->json('data.id');

    expect($bank->refresh()->current_balance)->toBe('70000.0000');

    $expenseTotal = (string) DB::table('journal_lines as jl')
        ->join('ledger_accounts as la', 'la.id', '=', 'jl.ledger_account_id')
        ->where('jl.user_id', $user->id)
        ->where('la.account_type', LedgerAccountType::EXPENSE->value)
        ->selectRaw('COALESCE(SUM(jl.debit_base_amount - jl.credit_base_amount), 0) as total')
        ->value('total');
    expect($expenseTotal)->toBe('0.0000');

    // 2. Partial repayments 12,500 then 10,000 -> remaining 7,500.0000
    $this->postJson("/api/v1/debt-receivables/{$recvId}/repayments", [
        'financial_account_id' => $bank->id,
        'payment_date' => '2026-02-01',
        'principal_received' => '12500.00',
    ])->assertOk()
        ->assertJsonPath('data.principal_outstanding', '17500.0000')
        ->assertJsonPath('data.status', 'partial');

    $this->postJson("/api/v1/debt-receivables/{$recvId}/repayments", [
        'financial_account_id' => $bank->id,
        'payment_date' => '2026-03-01',
        'principal_received' => '10000.00',
    ])->assertOk()
        ->assertJsonPath('data.principal_outstanding', '7500.0000')
        ->assertJsonPath('data.status', 'partial');

    // Overpayment rejected 422
    $this->postJson("/api/v1/debt-receivables/{$recvId}/repayments", [
        'financial_account_id' => $bank->id,
        'payment_date' => '2026-03-05',
        'principal_received' => '8000.00',
    ])->assertUnprocessable();

    // 3. Write-off remaining 7,500 -> hits Bad Debt Expense (7500.0000) and zeroes receivable
    $this->postJson("/api/v1/debt-receivables/{$recvId}/write-off", [
        'write_off_date' => '2026-04-01',
        'reason' => 'Forgiven balance',
    ])->assertOk()
        ->assertJsonPath('data.principal_outstanding', '0.0000')
        ->assertJsonPath('data.status', 'written_off');

    // Double write-off rejected 409
    $this->postJson("/api/v1/debt-receivables/{$recvId}/write-off", [
        'write_off_date' => '2026-04-02',
    ])->assertStatus(409);

    // 4. Interest-bearing loan repaid in full -> interest hits Income
    $intLoanId = (int) $this->postJson('/api/v1/debt-receivables', [
        'counterparty_name' => 'Nimal Silva',
        'currency_code' => 'LKR',
        'principal_lent' => '10000.00',
        'interest_rate' => '12.000000',
        'interest_convention' => 'simple',
        'lent_date' => '2026-01-01',
        'is_existing_receivable' => true,
    ])->assertCreated()->json('data.id');

    $this->postJson("/api/v1/debt-receivables/{$intLoanId}/repayments", [
        'financial_account_id' => $bank->id,
        'payment_date' => '2026-06-01',
        'principal_received' => '10000.00',
        'interest_received' => '500.00',
    ])->assertOk()
        ->assertJsonPath('data.status', 'repaid')
        ->assertJsonPath('data.principal_outstanding', '0.0000');

    $incomeTotal = (string) DB::table('journal_lines as jl')
        ->join('ledger_accounts as la', 'la.id', '=', 'jl.ledger_account_id')
        ->where('jl.user_id', $user->id)
        ->where('la.account_type', LedgerAccountType::INCOME->value)
        ->selectRaw('COALESCE(SUM(jl.credit_base_amount - jl.debit_base_amount), 0) as total')
        ->value('total');
    expect($incomeTotal)->toBe('500.0000');

    // Ledger balanced
    $totals = DB::table('journal_lines')
        ->where('user_id', $user->id)
        ->selectRaw('SUM(debit_base_amount) as d, SUM(credit_base_amount) as c')
        ->first();
    expect((string) $totals->d)->toBe((string) $totals->c);

    // Cross-tenant denial
    $this->actingAs($other);
    $this->postJson("/api/v1/debt-receivables/{$intLoanId}/write-off", [])->assertNotFound();
});
