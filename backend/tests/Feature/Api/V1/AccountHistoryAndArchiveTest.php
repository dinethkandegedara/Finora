<?php

declare(strict_types=1);

use App\Domains\Accounts\DTOs\TransferDto;
use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Accounts\Services\AccountReconciliationService;
use App\Domains\Accounts\Services\AccountTransferService;
use App\Domains\Identity\Models\User;
use App\Domains\Ledger\Services\SystemLedgerProvisioner;
use Database\Seeders\DatabaseSeeder;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

function createUserForHistory(string $baseCurrency = 'USD'): User
{
    $user = User::factory()->create();
    $user->financialProfile()->create(['base_currency_code' => $baseCurrency]);
    app(SystemLedgerProvisioner::class)->provisionForUser($user);

    return $user;
}

it('returns balance history time-series and paginated ledger register with running balance', function (): void {
    $user = createUserForHistory('USD');
    $accountService = app(AccountManagementService::class);
    $transferService = app(AccountTransferService::class);

    $bank = $accountService->create($user, [
        'name' => 'Checking',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '1000.0000',
        'opening_balance_date' => '2026-12-01',
    ]);
    $cash = $accountService->create($user, [
        'name' => 'Wallet',
        'account_type' => AccountType::CASH->value,
        'currency_code' => 'USD',
        'opening_balance' => '0.0000',
        'opening_balance_date' => '2026-12-01',
    ]);

    $transferService->transfer($user, new TransferDto(
        fromAccountId: $bank->id,
        toAccountId: $cash->id,
        sourceAmount: '150.0000',
        entryDate: '2026-12-05',
        description: 'ATM withdrawal',
    ));

    $this->actingAs($user);

    $historyRes = $this->getJson("/api/v1/financial-accounts/{$bank->id}/history?range=custom&from_date=2026-12-01&to_date=2026-12-06")
        ->assertOk()
        ->assertJsonPath('data.currency_code', 'USD');

    $points = $historyRes->json('data.points');
    expect($points)->toHaveCount(6);
    expect($points[0]['balance'])->toBe('1000.0000'); // 2026-12-01
    expect($points[3]['balance'])->toBe('1000.0000'); // 2026-12-04
    expect($points[4]['balance'])->toBe('850.0000');  // 2026-12-05
    expect($points[5]['balance'])->toBe('850.0000');  // 2026-12-06

    $registerRes = $this->getJson("/api/v1/financial-accounts/{$bank->id}/ledger-lines?per_page=10")
        ->assertOk()
        ->assertJsonPath('meta.pagination.total', 2);

    // Most recent first
    expect($registerRes->json('data.0.signed_delta'))->toBe('-150.0000');
    expect($registerRes->json('data.0.running_balance'))->toBe('850.0000');
    expect($registerRes->json('data.1.signed_delta'))->toBe('1000.0000');
    expect($registerRes->json('data.1.running_balance'))->toBe('1000.0000');
});

it('enforces safe archival, unarchive, active reconciliation guard, and hard-delete protection', function (): void {
    $user = createUserForHistory('USD');
    $accountService = app(AccountManagementService::class);
    $reconService = app(AccountReconciliationService::class);

    $activeWithBalance = $accountService->create($user, [
        'name' => 'Funded Bank',
        'account_type' => AccountType::BANK->value,
        'currency_code' => 'USD',
        'opening_balance' => '250.0000',
        'opening_balance_date' => '2026-12-01',
    ]);

    $emptyAccount = $accountService->create($user, [
        'name' => 'Empty Draft',
        'account_type' => AccountType::CASH->value,
        'currency_code' => 'USD',
        'opening_balance' => '0.0000',
        'opening_balance_date' => '2026-12-01',
    ]);

    $this->actingAs($user);

    // Hard-delete blocked when ledger history exists -> 409 ACCOUNT_HAS_HISTORY_ARCHIVE_INSTEAD
    $this->deleteJson("/api/v1/financial-accounts/{$activeWithBalance->id}")
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'ACCOUNT_HAS_HISTORY_ARCHIVE_INSTEAD');

    // Archiving blocked while an in-progress reconciliation exists
    $rec = $reconService->start($user, $activeWithBalance, '2026-12-10', '250.0000');
    $this->postJson("/api/v1/financial-accounts/{$activeWithBalance->id}/archive", [
        'force_archive_with_nonzero_balance' => true,
    ])->assertStatus(409);

    $reconService->cancel($user, $rec);

    // Archiving non-zero balance without explicit confirmation -> 422
    $this->postJson("/api/v1/financial-accounts/{$activeWithBalance->id}/archive", [])
        ->assertUnprocessable();

    // Archiving with explicit confirmation succeeds & deactivates ledger account
    $this->postJson("/api/v1/financial-accounts/{$activeWithBalance->id}/archive", [
        'force_archive_with_nonzero_balance' => true,
    ])
        ->assertOk()
        ->assertJsonPath('data.is_archived', true);

    expect($activeWithBalance->refresh()->ledgerAccount->is_active)->toBeFalse();

    // Unarchive restores active state
    $this->postJson("/api/v1/financial-accounts/{$activeWithBalance->id}/unarchive")
        ->assertOk()
        ->assertJsonPath('data.is_archived', false);

    expect($activeWithBalance->refresh()->ledgerAccount->is_active)->toBeTrue();

    // Account with zero history CAN be hard-deleted
    $this->deleteJson("/api/v1/financial-accounts/{$emptyAccount->id}")
        ->assertOk()
        ->assertJsonPath('data.deleted', true);
});
