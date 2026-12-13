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
use App\Domains\Ledger\Services\LedgerPostingService;
use App\Domains\Ledger\Services\LedgerReversalService;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('computes 3-level hierarchical roll-ups, refund contra-expenses, reversal cancellation, and prior period deltas', function (): void {
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => 'USD']);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    $accountService = app(AccountManagementService::class);
    $catService = app(CategoryManagementService::class);
    $posting = app(LedgerPostingService::class);
    $reverser = app(LedgerReversalService::class);

    $bank = $accountService->create($user, [
        'name' => 'Bank',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '5000.0000',
        'opening_balance_date' => '2026-11-01',
    ]);

    $transport = $catService->create($user, ['name' => 'Transport', 'domain_type' => CategoryDomainType::EXPENSE->value]);
    $vehicle = $catService->create($user, ['name' => 'Vehicle', 'domain_type' => CategoryDomainType::EXPENSE->value, 'parent_id' => $transport->id]);
    $oil = $catService->create($user, ['name' => 'Engine Oil', 'domain_type' => CategoryDomainType::EXPENSE->value, 'parent_id' => $vehicle->id]);

    $postExpense = function (int $ledgerId, string $amount, string $date, bool $isRefund = false) use ($user, $bank, $posting) {
        return $posting->post($user, new JournalPostingDraft(
            entryDate: $date,
            description: $isRefund ? 'Refund' : 'Expense',
            sourceType: 'manual_test',
            sourceId: null,
            lines: [
                new JournalLineDraft($ledgerId, $isRefund ? NormalBalance::CREDIT : NormalBalance::DEBIT, $amount, 'USD'),
                new JournalLineDraft($bank->ledger_account_id, $isRefund ? NormalBalance::DEBIT : NormalBalance::CREDIT, $amount, 'USD'),
            ],
        ));
    };

    // Prior period (Nov 16-30, exact 15-day window preceding Dec 1-15): 100.00 on Engine Oil
    $postExpense($oil->ledger_account_id, '100.0000', '2026-11-20');

    // Current period (Dec 1-15):
    // Direct on Transport: 50.00
    // Direct on Vehicle: 100.00 minus 20.00 refund = 80.00
    // Direct on Engine Oil: 70.00
    // Reversed entry on Engine Oil: 500.00 -> reversed -> nets to 0.00
    $postExpense($transport->ledger_account_id, '50.0000', '2026-12-02');
    $postExpense($vehicle->ledger_account_id, '100.0000', '2026-12-03');
    $postExpense($vehicle->ledger_account_id, '20.0000', '2026-12-04', isRefund: true);
    $postExpense($oil->ledger_account_id, '70.0000', '2026-12-05');
    $toReverse = $postExpense($oil->ledger_account_id, '500.0000', '2026-12-06');
    $reverser->reverse($user, $toReverse, 'Duplicate charge', '2026-12-06');

    $this->actingAs($user);

    // Rolled up totals: Oil=70, Vehicle=80+70=150, Transport=50+150=200 (zero double counting!)
    // Prior Transport rolled up = 100 -> delta_percent = +100.00%
    $this->getJson('/api/v1/categories/summary?domain_type=expense&date_from=2026-12-01&date_to=2026-12-15&compare_prior=1')
        ->assertOk()
        ->assertJsonPath('data.domain_total_base', '200.0000')
        ->assertJsonPath('data.prior_domain_total_base', '100.0000')
        ->assertJsonPath('data.categories.0.direct_base_total', '50.0000')
        ->assertJsonPath('data.categories.0.rolled_up_base_total', '200.0000')
        ->assertJsonPath('data.categories.0.share_of_domain_percent', '100.00')
        ->assertJsonPath('data.categories.0.delta_percent', '100.00')
        ->assertJsonPath('data.categories.0.children.0.direct_base_total', '80.0000')
        ->assertJsonPath('data.categories.0.children.0.rolled_up_base_total', '150.0000')
        ->assertJsonPath('data.categories.0.children.0.children.0.rolled_up_base_total', '70.0000');
});
