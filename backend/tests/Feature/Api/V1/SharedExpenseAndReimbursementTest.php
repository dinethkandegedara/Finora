<?php

declare(strict_types=1);

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Services\CategoryManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Enums\SystemLedgerKey;
use App\Domains\Ledger\Services\LedgerBalanceService;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\LedgerInvariantAssertions;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('posts equal and 100% reimbursable shared expenses, settles multi-split reimbursements with zero income distortion, guards overpayments, and forgives uncollectible shares', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);
    $other = User::factory()->create();

    $bank = app(AccountManagementService::class)->create($user, [
        'name' => 'Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '1000.0000',
        'opening_balance_date' => '2026-12-01',
    ]);
    $dining = app(CategoryManagementService::class)->create($user, [
        'name' => 'Dining Out',
        'domain_type' => CategoryDomainType::EXPENSE->value,
    ]);
    $travel = app(CategoryManagementService::class)->create($user, [
        'name' => 'Work Travel',
        'domain_type' => CategoryDomainType::EXPENSE->value,
    ]);

    $this->actingAs($user);

    // 1. 3-way equal split of $100.00 -> self 33.34, Alex 33.33, Sam 33.33 (Dining ledger ONLY gets 33.34!)
    $dinnerRes = $this->withHeader('Idempotency-Key', 'sh-exp-1')
        ->postJson('/api/v1/shared-expenses', [
            'financial_account_id' => $bank->id,
            'category_id' => $dining->id,
            'transaction_date' => '2026-12-10',
            'total_amount' => '100.00',
            'description' => 'Group Dinner',
            'split_mode' => 'equal_split',
            'include_self' => true,
            'participants' => [
                ['participant_name' => 'Alex'],
                ['participant_name' => 'Sam'],
            ],
        ]);

    $dinnerRes->assertCreated()
        ->assertJsonPath('data.personal_share_amount', '33.3400')
        ->assertJsonPath('data.reimbursable_share_amount', '66.6600')
        ->assertJsonCount(2, 'data.splits');

    $alexSplitId = (int) $dinnerRes->json('data.splits.0.id');
    $samSplitId = (int) $dinnerRes->json('data.splits.1.id');

    // Verify Dining expense ledger has ONLY 33.34 (not 100.00!)
    $balanceSvc = app(LedgerBalanceService::class);
    $diningBal = $balanceSvc->getBalanceAsOf($user, $dining->ledgerAccount)->nativeBalance;
    expect($diningBal)->toBe('33.3400');

    // 2. 100% Work-Reimbursable hotel $200.00 -> ZERO personal expense!
    $workRes = $this->withHeader('Idempotency-Key', 'sh-exp-2')
        ->postJson('/api/v1/shared-expenses', [
            'financial_account_id' => $bank->id,
            'category_id' => $travel->id,
            'transaction_date' => '2026-12-11',
            'total_amount' => '200.00',
            'description' => 'Client Hotel',
            'split_mode' => 'full_reimbursable',
            'participants' => [
                ['participant_name' => 'Employer Corp'],
            ],
        ]);

    $workRes->assertCreated()
        ->assertJsonPath('data.personal_share_amount', '0.0000')
        ->assertJsonPath('data.reimbursable_share_amount', '200.0000');

    expect($balanceSvc->getBalanceAsOf($user, $travel->ledgerAccount)->nativeBalance)->toBe('0.0000');
    $empSplitId = (int) $workRes->json('data.splits.0.id');

    // Receivable ledger balance = 66.66 + 200.00 = 266.66
    $recvLedger = app(SystemLedgerProvisioner::class)->getSystemAccount($user, SystemLedgerKey::SHARED_EXPENSE_RECEIVABLE);
    expect($balanceSvc->getBalanceAsOf($user, $recvLedger)->nativeBalance)->toBe('266.6600');

    // 3. Overpayment rejected with 422
    $this->withHeader('Idempotency-Key', 'reimb-bad-1')
        ->postJson('/api/v1/shared-expenses/reimbursements', [
            'financial_account_id' => $bank->id,
            'received_date' => '2026-12-12',
            'allocations' => [
                ['shared_expense_split_id' => $alexSplitId, 'amount' => '50.00'],
            ],
        ])->assertStatus(422);

    // 4. Lump-sum reimbursement settling Alex (33.33 full) + Employer (100.00 partial)
    $this->withHeader('Idempotency-Key', 'reimb-ok-1')
        ->postJson('/api/v1/shared-expenses/reimbursements', [
            'financial_account_id' => $bank->id,
            'received_date' => '2026-12-12',
            'allocations' => [
                ['shared_expense_split_id' => $alexSplitId, 'amount' => '33.33'],
                ['shared_expense_split_id' => $empSplitId, 'amount' => '100.00'],
            ],
        ])
        ->assertCreated()
        ->assertJsonPath('data.updated_splits.0.status', 'settled')
        ->assertJsonPath('data.updated_splits.1.status', 'partial');

    // Settle remaining 100.00 from Employer
    $this->withHeader('Idempotency-Key', 'reimb-ok-2')
        ->postJson('/api/v1/shared-expenses/reimbursements', [
            'financial_account_id' => $bank->id,
            'received_date' => '2026-12-13',
            'allocations' => [
                ['shared_expense_split_id' => $empSplitId, 'amount' => '100.00'],
            ],
        ])
        ->assertCreated()
        ->assertJsonPath('data.updated_splits.0.status', 'settled');

    // 5. Forgive Sam's 33.33 -> clears receivable to 0.0000 and reclassifies to Dining (33.34 + 33.33 = 66.67)
    $this->postJson("/api/v1/shared-expenses/splits/{$samSplitId}/forgive", ['reason' => 'My treat'])
        ->assertOk()
        ->assertJsonPath('data.status', 'forgiven');

    expect($balanceSvc->getBalanceAsOf($user, $recvLedger)->nativeBalance)->toBe('0.0000');
    expect($balanceSvc->getBalanceAsOf($user, $dining->ledgerAccount)->nativeBalance)->toBe('66.6700');

    // Verify Income analytics remains 0.0000 (zero income distortion from reimbursements!)
    $this->getJson('/api/v1/income/analytics')
        ->assertOk()
        ->assertJsonPath('data.summary.total_net_base', '0.0000');

    LedgerInvariantAssertions::assertLedgerBalanced($user);

    // 6. Cross-tenant denial
    $this->actingAs($other);
    $this->postJson("/api/v1/shared-expenses/splits/{$alexSplitId}/forgive")->assertNotFound();
});
