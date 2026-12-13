<?php

declare(strict_types=1);

use App\Domains\Accounts\DTOs\TransferDto;
use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Accounts\Services\AccountTransferService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;
use Tests\Support\LedgerInvariantAssertions;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

function createUserForRecon(string $baseCurrency = 'USD'): User
{
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => $baseCurrency]);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    return $user;
}

it('executes full reconciliation lifecycle with zero discrepancy, carry-forward, and adjustment posting', function (): void {
    $user = createUserForRecon('USD');
    $accountService = app(AccountManagementService::class);
    $transferService = app(AccountTransferService::class);

    $checking = $accountService->create($user, [
        'name' => 'Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '1000.0000',
        'opening_balance_date' => '2026-12-01',
    ]);
    $savings = $accountService->create($user, [
        'name' => 'Savings',
        'account_type' => AccountType::SAVINGS->value,
        'currency_code' => 'USD',
        'opening_balance' => '0.0000',
        'opening_balance_date' => '2026-12-01',
    ]);

    $transferService->transfer($user, new TransferDto(
        fromAccountId: $checking->id,
        toAccountId: $savings->id,
        sourceAmount: '200.0000',
        entryDate: '2026-12-05',
        description: 'Transfer to savings',
    ));

    $this->actingAs($user);

    // 1. Start reconciliation for Checking with statement_balance = 800.0000
    $startRes = $this->postJson("/api/v1/financial-accounts/{$checking->id}/reconciliations", [
        'statement_date' => '2026-12-10',
        'statement_balance' => '800.0000',
    ])->assertCreated();

    $recId = (int) $startRes->json('data.reconciliation.id');
    $lines = $startRes->json('data.lines');
    expect($lines)->toHaveCount(2);
    expect($startRes->json('data.reconciliation.discrepancy'))->toBe('800.0000');

    // Cannot start a second concurrent in_progress reconciliation
    $this->postJson("/api/v1/financial-accounts/{$checking->id}/reconciliations", [
        'statement_date' => '2026-12-11',
        'statement_balance' => '800.0000',
    ])->assertStatus(409);

    // Finalizing before clearing fails with RECONCILIATION_DISCREPANCY_UNRESOLVED
    $this->postJson("/api/v1/financial-accounts/{$checking->id}/reconciliations/{$recId}/finalize", [
        'post_adjustment_if_needed' => false,
    ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'RECONCILIATION_DISCREPANCY_UNRESOLVED');

    // Clear both lines -> cleared_balance = 800.0000, discrepancy = 0.0000
    $lineIds = array_map(fn (array $l): int => (int) $l['journal_line_id'], $lines);
    $this->patchJson("/api/v1/financial-accounts/{$checking->id}/reconciliations/{$recId}/items", [
        'clear_line_ids' => $lineIds,
    ])
        ->assertOk()
        ->assertJsonPath('data.reconciliation.cleared_balance', '800.0000')
        ->assertJsonPath('data.reconciliation.discrepancy', '0.0000');

    // Finalize cleanly with zero adjustment
    $this->postJson("/api/v1/financial-accounts/{$checking->id}/reconciliations/{$recId}/finalize", [])
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.adjustment_journal_entry_id', null);

    // 2. Second reconciliation carries forward 800.0000 starting_cleared_balance and posts adjustment for -15.0000 bank fee
    $rec2Res = $this->postJson("/api/v1/financial-accounts/{$checking->id}/reconciliations", [
        'statement_date' => '2026-12-14',
        'statement_balance' => '785.0000',
    ])
        ->assertCreated()
        ->assertJsonPath('data.reconciliation.starting_cleared_balance', '800.0000')
        ->assertJsonPath('data.reconciliation.discrepancy', '-15.0000');

    $rec2Id = (int) $rec2Res->json('data.reconciliation.id');
    expect($rec2Res->json('data.lines'))->toHaveCount(0); // Previous cleared lines excluded

    $finalize2 = $this->postJson("/api/v1/financial-accounts/{$checking->id}/reconciliations/{$rec2Id}/finalize", [
        'post_adjustment_if_needed' => true,
    ])
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.cleared_balance', '785.0000')
        ->assertJsonPath('data.discrepancy', '0.0000');

    expect($finalize2->json('data.adjustment_journal_entry_id'))->not->toBeNull();
    expect($checking->refresh()->current_balance)->toBe('785.0000');

    // List history
    $this->getJson("/api/v1/financial-accounts/{$checking->id}/reconciliations")
        ->assertOk()
        ->assertJsonCount(2, 'data');

    LedgerInvariantAssertions::assertLedgerBalanced($user);
    LedgerInvariantAssertions::assertTrialBalanceZeroDrift($user);
});

it('cancels an in-progress reconciliation without leaving cleared items behind', function (): void {
    $user = createUserForRecon('USD');
    $accountService = app(AccountManagementService::class);

    $checking = $accountService->create($user, [
        'name' => 'Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '500.0000',
        'opening_balance_date' => '2026-12-01',
    ]);

    $this->actingAs($user);

    $startRes = $this->postJson("/api/v1/financial-accounts/{$checking->id}/reconciliations", [
        'statement_date' => '2026-12-10',
        'statement_balance' => '500.0000',
    ])->assertCreated();

    $recId = (int) $startRes->json('data.reconciliation.id');
    $lineId = (int) $startRes->json('data.lines.0.journal_line_id');

    $this->patchJson("/api/v1/financial-accounts/{$checking->id}/reconciliations/{$recId}/items", [
        'clear_line_ids' => [$lineId],
    ])->assertOk();

    $this->postJson("/api/v1/financial-accounts/{$checking->id}/reconciliations/{$recId}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    // Starting a new reconciliation succeeds and the line is still available to clear
    $newRes = $this->postJson("/api/v1/financial-accounts/{$checking->id}/reconciliations", [
        'statement_date' => '2026-12-10',
        'statement_balance' => '500.0000',
    ])->assertCreated();

    expect($newRes->json('data.lines'))->toHaveCount(1);
    expect($newRes->json('data.lines.0.is_cleared'))->toBeFalse();
});
