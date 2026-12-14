<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\DTOs\JournalLineDraft;
use App\Domains\Ledger\DTOs\JournalPostingDraft;
use App\Domains\Ledger\Enums\NormalBalance;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use App\Domains\Transactions\DTOs\CustomDomainTransactionDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Services\TransactionPostingService;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\LedgerInvariantAssertions;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('posts multi-leg loan repayment (principal + interest) via postCustomJournalTransaction with zero drift', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    $provisioner = app(SystemLedgerProvisioner::class);
    $provisioner->provisionForUser($user);

    $accService = app(AccountManagementService::class);
    $catService = app(CategoryManagementService::class);
    $txnService = app(TransactionPostingService::class);

    $bank = $accService->create($user, [
        'name' => 'Bank', 'account_type' => AccountType::BANK->value, 'currency_code' => 'USD', 'opening_balance' => '5000.0000', 'opening_balance_date' => '2026-12-01',
    ]);
    $loanCat = $catService->create($user, ['name' => 'Personal Loans', 'domain_type' => CategoryDomainType::LIABILITY->value]);
    $interestLedger = $provisioner->getSystemAccount($user, SystemLedgerKey::LOAN_INTEREST_EXPENSE);

    // 3-line journal: DR Liability Principal (800) + DR Loan Interest (200) / CR Bank (1000)
    $txn = $txnService->postCustomJournalTransaction($user, new CustomDomainTransactionDto(
        transactionType: TransactionType::DEBT_REPAYMENT,
        financialAccountId: $bank->id,
        transactionDate: '2026-12-10',
        amount: '1000.0000',
        description: 'Monthly Loan Installment #1',
        journalDraft: new JournalPostingDraft(
            entryDate: '2026-12-10',
            description: 'Loan Installment #1',
            sourceType: 'liability_repayment',
            sourceId: 42,
            lines: [
                new JournalLineDraft($loanCat->ledger_account_id, NormalBalance::DEBIT, '800.0000', 'USD'),
                new JournalLineDraft($interestLedger->id, NormalBalance::DEBIT, '200.0000', 'USD'),
                new JournalLineDraft($bank->ledger_account_id, NormalBalance::CREDIT, '1000.0000', 'USD'),
            ],
        ),
        sourceModule: 'liabilities',
        sourceRecordId: 42,
        categoryId: $loanCat->id,
    ));

    expect($txn->transaction_type)->toBe(TransactionType::DEBT_REPAYMENT);
    expect($txn->source_module)->toBe('liabilities');
    expect($txn->source_record_id)->toBe(42);
    expect($txn->journalEntry->lines)->toHaveCount(3);
    expect($bank->refresh()->current_balance)->toBe('4000.0000');

    LedgerInvariantAssertions::assertLedgerBalanced($user);
    LedgerInvariantAssertions::assertTrialBalanceZeroDrift($user);
});
